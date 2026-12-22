<?php

namespace App\Services;

use App\Models\ImportHistory;
use App\Models\Mobil;
use App\Models\TireBatteryHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LegacyTireBatteryImportService
{
    /**
     * Import legacy Rentcar history_ban.sql rows strictly BEFORE cutoffDate (default 2025-05-01).
     * Idempotent via unique `source_key` ('LEGACY:<id>') — never duplicates or touches Odoo rows.
     */
    public function importFromSqlFile(string $filePath, string $cutoffDate = TireBatteryHistory::ODOO_CUTOFF_DATE): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException("File SQL tidak ditemukan atau tidak dapat dibaca: {$filePath}");
        }

        // Preload mobil lookup by chassis & normalized plate for model enrichment
        $modelByChassis = [];
        $modelByPlate = [];
        foreach (Mobil::select(['nomor_chassis', 'nomor_polisi', 'nopol', 'model'])->get() as $m) {
            $mdl = trim((string) ($m->model ?? ''));
            if ($mdl === '') {
                continue;
            }
            $ch = strtoupper(trim((string) ($m->nomor_chassis ?? '')));
            if ($ch !== '' && !isset($modelByChassis[$ch])) {
                $modelByChassis[$ch] = $mdl;
            }
            foreach ([$m->nomor_polisi, $m->nopol] as $pVal) {
                $np = TireBatteryHistory::normalizePlate($pVal);
                if ($np !== '' && !isset($modelByPlate[$np])) {
                    $modelByPlate[$np] = $mdl;
                }
            }
        }

        $isGz = str_ends_with(strtolower($filePath), '.gz');
        if (!$isGz) {
            $fh = @fopen($filePath, 'rb');
            if ($fh) {
                $magic = fread($fh, 2);
                fclose($fh);
                $isGz = ($magic === "\x1f\x8b");
            }
        }

        $handle = $isGz ? @gzopen($filePath, 'rb') : @fopen($filePath, 'rb');
        if (!$handle) {
            throw new \RuntimeException("Gagal membuka file SQL: {$filePath}");
        }

        $inHistoryBanInsert = false;
        $batch = [];
        $now = now();

        $totalParsed = 0;
        $importedBan = 0;
        $importedAki = 0;
        $skippedCutoff = 0;
        $skippedInvalid = 0;
        $bytesRead = 0;
        $maxBytes = 100 * 1024 * 1024; // 100 MB decompressed safety cap against gzip bombs

        $flushBatch = function () use (&$batch): void {
            if (empty($batch)) {
                return;
            }
            TireBatteryHistory::upsert(
                $batch,
                ['source_key'],
                [
                    'source',
                    'type',
                    'transaction_date',
                    'nomor_polisi',
                    'nomor_chassis',
                    'model',
                    'posisi_km',
                    'position_or_product',
                    'brand',
                    'code',
                    'note',
                    'updated_at',
                ]
            );
            $batch = [];
        };

        try {
            DB::beginTransaction();

            while (($line = $isGz ? @gzgets($handle, 1048576) : @fgets($handle)) !== false) {
                $bytesRead += strlen($line);
                if ($bytesRead > $maxBytes) {
                    throw new \RuntimeException('Ukuran file SQL terdekompresi melebihi batas aman 100 MB.');
                }
                $trimmed = trim($line);
                if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '/*')) {
                    continue;
                }

                if (preg_match('/^INSERT\s+INTO\s+`?history_ban`?/i', $trimmed)) {
                    $inHistoryBanInsert = true;
                    // Check if single-line INSERT with tuples on same line
                    $valPos = stripos($trimmed, 'VALUES');
                    if ($valPos === false) {
                        continue;
                    }
                    $trimmed = trim(substr($trimmed, $valPos + 6));
                    if ($trimmed === '') {
                        continue;
                    }
                } elseif (!$inHistoryBanInsert) {
                    continue;
                }

                // Parse tuple lines like: (1, '2016-08-31', 'AD-1205-JF', 'MHL684...', 'AKI', 0, 'AKI I', 'YUASA', 'N70Z'),
                $tuples = $this->extractTuplesFromLine($trimmed);
                foreach ($tuples as $cols) {
                    if (count($cols) < 9) {
                        $skippedInvalid++;
                        continue;
                    }

                    $totalParsed++;
                    $legacyId = (int) $cols[0];
                    $rawDate = trim((string) $cols[1]);
                    $rawPlate = trim((string) $cols[2]);
                    $rawChassis = strtoupper(trim((string) $cols[3]));
                    $rawType = strtoupper(trim((string) $cols[4]));
                    $km = (int) $cols[5];
                    $product = trim((string) $cols[6]);
                    $brand = trim((string) $cols[7]);
                    $code = trim((string) $cols[8]);

                    if (!in_array($rawType, [TireBatteryHistory::TYPE_BAN, TireBatteryHistory::TYPE_AKI], true)) {
                        $skippedInvalid++;
                        continue;
                    }

                    $validDate = null;
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) && $rawDate !== '0000-00-00') {
                        $validDate = $rawDate;
                    }

                    // Enforce clean cutoff (< 2025-05-01) so zero overlap with Odoo
                    if ($validDate !== null && $validDate >= $cutoffDate) {
                        $skippedCutoff++;
                        continue;
                    }

                    $cleanPlate = TireBatteryHistory::normalizePlate($rawPlate);
                    $model = $modelByChassis[$rawChassis] ?? $modelByPlate[$cleanPlate] ?? null;

                    $batch[] = [
                        'source' => 'legacy',
                        'source_key' => 'LEGACY:' . $legacyId,
                        'type' => $rawType,
                        'transaction_date' => $validDate,
                        'nomor_polisi' => mb_substr($cleanPlate, 0, 30, 'UTF-8'),
                        'nomor_chassis' => $rawChassis !== '' ? mb_substr($rawChassis, 0, 75, 'UTF-8') : null,
                        'model' => $model !== null ? mb_substr($model, 0, 150, 'UTF-8') : null,
                        'posisi_km' => max(0, $km),
                        'position_or_product' => $product !== '' ? mb_substr($product, 0, 255, 'UTF-8') : null,
                        'brand' => $brand !== '' ? mb_substr($brand, 0, 120, 'UTF-8') : null,
                        'code' => $code !== '' ? mb_substr($code, 0, 150, 'UTF-8') : null,
                        'note' => null,
                        'odoo_id' => null,
                        'odoo_lot_id' => null,
                        'odoo_write_date' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    if ($rawType === TireBatteryHistory::TYPE_BAN) {
                        $importedBan++;
                    } else {
                        $importedAki++;
                    }

                    if (count($batch) >= 500) {
                        $flushBatch();
                    }
                }

                if (str_ends_with($trimmed, ';')) {
                    $inHistoryBanInsert = false;
                }
            }

            $flushBatch();

            if ($totalParsed === 0) {
                throw new \RuntimeException('File SQL tidak berisi data tabel history_ban yang valid. Tidak ada data yang diubah.');
            }

            DB::commit();

            $totalImported = $importedBan + $importedAki;

            ImportHistory::create([
                'source' => 'Legacy SQL (history_ban)',
                'status' => 'Success',
                'items' => $totalImported,
                'details' => "Imported {$importedBan} Ban & {$importedAki} Aki legacy records (< {$cutoffDate}). Skipped {$skippedCutoff} overlap rows (>= {$cutoffDate}).",
            ]);

            return [
                'success' => true,
                'message' => "Berhasil impor {$totalImported} data legacy (< {$cutoffDate}): {$importedBan} Ban, {$importedAki} Aki ({$skippedCutoff} data >= {$cutoffDate} dilewati untuk mencegah duplikat dengan Odoo).",
                'total_parsed' => $totalParsed,
                'imported_total' => $totalImported,
                'imported_ban' => $importedBan,
                'imported_aki' => $importedAki,
                'skipped_cutoff' => $skippedCutoff,
                'skipped_invalid' => $skippedInvalid,
            ];
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            Log::error('LegacyTireBatteryImportService error: ' . $e->getMessage());
            throw $e;
        } finally {
            if ($isGz) {
                @gzclose($handle);
            } else {
                @fclose($handle);
            }
        }
    }

    /**
     * Parse one or more SQL value tuples on a line safely respecting single-quoted strings and backslash escapes.
     *
     * @return array<int, array<int, string|null>>
     */
    protected function extractTuplesFromLine(string $line): array
    {
        $tuples = [];
        $len = strlen($line);
        $i = 0;

        while ($i < $len) {
            // Seek next '('
            while ($i < $len && $line[$i] !== '(') {
                $i++;
            }
            if ($i >= $len) {
                break;
            }
            $i++; // skip '('

            $cols = [];
            $cur = '';
            $inQuote = false;
            $wasQuoted = false;

            while ($i < $len) {
                $ch = $line[$i];
                if ($inQuote) {
                    if ($ch === '\\' && $i + 1 < $len) {
                        $next = $line[$i + 1];
                        $cur .= match ($next) {
                            'n' => "\n",
                            'r' => "\r",
                            't' => "\t",
                            '0' => "\0",
                            default => $next,
                        };
                        $i += 2;
                        continue;
                    }
                    if ($ch === "'" && $i + 1 < $len && $line[$i + 1] === "'") {
                        $cur .= "'";
                        $i += 2;
                        continue;
                    }
                    if ($ch === "'") {
                        $inQuote = false;
                        $i++;
                        continue;
                    }
                    $cur .= $ch;
                    $i++;
                } else {
                    if ($ch === "'") {
                        $inQuote = true;
                        $wasQuoted = true;
                        $i++;
                        continue;
                    }
                    if ($ch === ',') {
                        $val = $wasQuoted ? $cur : trim($cur);
                        $cols[] = (!$wasQuoted && strtoupper($val) === 'NULL') ? null : $val;
                        $cur = '';
                        $wasQuoted = false;
                        $i++;
                        continue;
                    }
                    if ($ch === ')') {
                        $val = $wasQuoted ? $cur : trim($cur);
                        $cols[] = (!$wasQuoted && strtoupper($val) === 'NULL') ? null : $val;
                        $i++;
                        break;
                    }
                    $cur .= $ch;
                    $i++;
                }
            }

            if (!empty($cols)) {
                $tuples[] = $cols;
            }
        }

        return $tuples;
    }
}
