<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Mobil;
use App\Models\MobilRentalStart;
use App\Models\Htransaksi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class BatchProductExportController extends Controller
{
    /**
     * Safely parse a date string.
     */
    private function safeParseDate($value, string $format = 'd-m-Y', string $default = '-'): string
    {
        if (empty($value) || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
            return $default;
        }
        try {
            return Carbon::parse($value)->format($format);
        } catch (\Exception $e) {
            return $default;
        }
    }

    /**
     * Parse models input from either array or delimiter-separated string.
     */
    private function parseModels($rawModels): array
    {
        if (is_array($rawModels)) {
            $models = $rawModels;
        } elseif (is_string($rawModels)) {
            if (strpos($rawModels, '|||') !== false) {
                $models = explode('|||', $rawModels);
            } else {
                $models = preg_split('/[\r\n;]+/', $rawModels);
            }
        } else {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('trim', $models))));
    }

    /**
     * Parse plate numbers input from either array or delimiter-separated string.
     */
    private function parsePlates($rawPlates): array
    {
        if (is_array($rawPlates)) {
            $plates = $rawPlates;
        } elseif (is_string($rawPlates)) {
            if (strpos($rawPlates, '|||') !== false) {
                $plates = explode('|||', $rawPlates);
            } else {
                $plates = preg_split('/[\r\n,;]+/', $rawPlates);
            }
        } else {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('trim', $plates))));
    }

    /**
     * Normalize plate number (uppercase, no spaces or dashes) for reliable lookup across Excel imports.
     */
    private function normalizePlate(string $plate): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/', '', trim($plate)));
    }

    /**
     * Score a Mobil record so when duplicate rows share a plate, we pick the richest Odoo-synced profile.
     */
    private function scoreMobilRecord(Mobil $m): int
    {
        $score = 0;
        if (!empty($m->nomor_chassis)) $score += 10;
        if (!empty($m->model)) $score += 5;
        if ($m->last_km !== null) $score += 8;
        if (!empty($m->tanggal_penyerahan)) $score += 6;
        if (!empty($m->latest_customer)) $score += 8;
        if (!empty($m->tanggal_pembelian) && $m->tanggal_pembelian !== '0000-00-00') $score += 3;
        return $score;
    }

    /**
     * Resolve vehicles by normalized plates.
     * Returns ['bestByPlate' => [cleanPlate => Mobil], 'allChassis' => [...], 'chassisByPlate' => [cleanPlate => [...]]]
     */
    private function resolveVehiclesByPlates(array $plates): array
    {
        $cleanPlates = array_values(array_unique(array_filter(array_map(
            fn ($p) => $this->normalizePlate((string) $p),
            $plates
        ))));

        if (empty($cleanPlates)) {
            return ['bestByPlate' => [], 'allChassis' => [], 'chassisByPlate' => []];
        }

        $placeholders = implode(',', array_fill(0, count($cleanPlates), '?'));
        $mobilRows = Mobil::whereRaw(
            "REPLACE(REPLACE(UPPER(TRIM(nomor_polisi)), ' ', ''), '-', '') IN ({$placeholders})"
            . " OR REPLACE(REPLACE(UPPER(TRIM(nopol)), ' ', ''), '-', '') IN ({$placeholders})",
            array_merge($cleanPlates, $cleanPlates)
        )->get();

        $bestByPlate = [];
        $bestScore = [];
        $chassisByPlate = [];
        $allChassis = [];

        foreach ($mobilRows as $m) {
            $keys = array_unique(array_filter([
                $this->normalizePlate((string) ($m->nomor_polisi ?? '')),
                $this->normalizePlate((string) ($m->nopol ?? '')),
            ]));
            $score = $this->scoreMobilRecord($m);
            $ch = trim((string) $m->nomor_chassis);

            foreach ($keys as $k) {
                if (!in_array($k, $cleanPlates, true)) {
                    continue;
                }
                if (!isset($bestByPlate[$k]) || $score > ($bestScore[$k] ?? -1)) {
                    $bestByPlate[$k] = $m;
                    $bestScore[$k] = $score;
                }
                if ($ch !== '') {
                    $chassisByPlate[$k][$ch] = $ch;
                    $allChassis[$ch] = $ch;
                }
            }
        }

        return [
            'bestByPlate' => $bestByPlate,
            'allChassis' => array_values($allChassis),
            'chassisByPlate' => array_map('array_values', $chassisByPlate),
        ];
    }

    /**
     * Summarize all-customer closed maintenance cost per normalized plate (deduplicated by htransaksi.id).
     */
    private function summarizeAllCustomerCostByPlates(array $cleanPlates, ?string $startDate = null, ?string $endDate = null): Collection
    {
        $cleanPlates = array_values(array_unique(array_filter($cleanPlates)));
        if (empty($cleanPlates)) {
            return collect();
        }

        $closedStates = ['done', '2binvoiced', 'close'];
        $placeholders = implode(',', array_fill(0, count($cleanPlates), '?'));

        $distinctPairs = Htransaksi::query()
            ->from('htransaksi as h2')
            ->join('mobil as m', 'h2.nomor_chassis', '=', 'm.nomor_chassis')
            ->whereRaw(
                "REPLACE(REPLACE(UPPER(TRIM(m.nomor_polisi)), ' ', ''), '-', '') IN ({$placeholders})",
                $cleanPlates
            )
            ->where(function ($q) use ($closedStates) {
                $q->whereIn('h2.state', $closedStates)
                    ->orWhereNull('h2.state')
                    ->orWhere('h2.state', '');
            })
            ->where(function ($q) {
                $q->where('h2.state', '!=', 'cancel')
                    ->orWhereNull('h2.state');
            });

        if ($startDate && $endDate) {
            $distinctPairs->whereBetween('h2.tanggal_job', [$startDate, $endDate]);
        } elseif ($startDate) {
            $distinctPairs->where('h2.tanggal_job', '>=', $startDate);
        } elseif ($endDate) {
            $distinctPairs->where('h2.tanggal_job', '<=', $endDate);
        }

        $distinctPairs->selectRaw(
            "DISTINCT h2.id as h_id, REPLACE(REPLACE(UPPER(TRIM(m.nomor_polisi)), ' ', ''), '-', '') as plate_key"
        );

        return Htransaksi::query()
            ->from('htransaksi as h')
            ->joinSub($distinctPairs, 'p', function ($join) {
                $join->on('p.h_id', '=', 'h.id');
            })
            ->selectRaw('p.plate_key, COUNT(*) as tx_count, SUM(COALESCE(h.harga_total, 0)) as total_cost, SUM(COALESCE(h.harga_pajak, 0)) as total_tax')
            ->groupBy('p.plate_key')
            ->get()
            ->keyBy('plate_key');
    }

    /**
     * Build the 12-column Vehicle Profile + All-Customer Maintenance Cost rows for a list of plates.
     */
    private function buildVehicleProfileRows(array $plates, ?string $startDate = null, ?string $endDate = null): array
    {
        $resolved = $this->resolveVehiclesByPlates($plates);
        $bestByPlate = $resolved['bestByPlate'];

        $cleanPlates = array_values(array_unique(array_filter(array_map(
            fn ($p) => $this->normalizePlate((string) $p),
            $plates
        ))));

        $costByPlate = $this->summarizeAllCustomerCostByPlates($cleanPlates, $startDate, $endDate);

        // Fallback lookup from mobil_rental_starts (latest customer per plate by first_out_date desc)
        $latestMrsByPlate = [];
        if (!empty($cleanPlates) && Schema::hasTable('mobil_rental_starts')) {
            $mrsRows = MobilRentalStart::whereIn('nomor_polisi', $cleanPlates)
                ->orderByDesc('first_out_date')
                ->orderByDesc('id')
                ->get();
            foreach ($mrsRows as $mrs) {
                $pk = $this->normalizePlate((string) $mrs->nomor_polisi);
                if (!isset($latestMrsByPlate[$pk])) {
                    $latestMrsByPlate[$pk] = $mrs;
                }
            }
        }

        $rows = [];
        $seenClean = [];

        foreach ($plates as $rawPlate) {
            $cleanKey = $this->normalizePlate((string) $rawPlate);
            if ($cleanKey === '' || isset($seenClean[$cleanKey])) {
                continue;
            }
            $seenClean[$cleanKey] = true;

            /** @var Mobil|null $v */
            $v = $bestByPlate[$cleanKey] ?? null;
            $stat = $costByPlate->get($cleanKey);
            $mrs = $latestMrsByPlate[$cleanKey] ?? null;

            $lotSerial = ($v && !empty(trim((string) $v->nomor_polisi))) ? trim((string) $v->nomor_polisi) : trim((string) $rawPlate);
            $chassis = ($v && !empty(trim((string) $v->nomor_chassis))) ? trim((string) $v->nomor_chassis) : '-';
            $product = ($v && !empty(trim((string) $v->model))) ? trim((string) $v->model) : '-';
            $tahun = ($v && !empty(trim((string) $v->tahun_pembuatan))) ? trim((string) $v->tahun_pembuatan) : '-';

            // Tanggal Penyerahan Mobil (fallback to Tanggal Pembelian if empty)
            $penyerahanRaw = $v ? $v->tanggal_penyerahan : null;
            $pembelianRaw = $v ? $v->tanggal_pembelian : null;
            $isPenyerahanFallback = false;
            $penyerahanFormatted = $this->safeParseDate($penyerahanRaw, 'd-m-Y', '');
            if ($penyerahanFormatted === '') {
                $penyerahanFormatted = $this->safeParseDate($pembelianRaw, 'd-m-Y', '-');
                if ($penyerahanFormatted !== '-') {
                    $isPenyerahanFallback = true;
                }
            }

            // Latest Customer + Sales Team + Lokasi Pemakaian + Actual Start / End Rental + KM Start Sewa (Latest Customer)
            $customerLatest = ($v && !empty($v->latest_customer))
                ? trim((string) $v->latest_customer)
                : (($mrs && !empty($mrs->nama_customer)) ? trim((string) $mrs->nama_customer) : '-');
            $salesTeam = ($v && !empty(trim((string) ($v->latest_sales_team ?? ''))))
                ? trim((string) $v->latest_sales_team)
                : '-';
            $lokasiPemakaian = ($v && !empty(trim((string) ($v->lokasi_pemakaian ?? ''))))
                ? trim((string) $v->lokasi_pemakaian)
                : '-';

            $startSewaRaw = ($v && !empty($v->latest_start_sewa))
                ? $v->latest_start_sewa
                : (($mrs && !empty($mrs->tanggal_start_sewa)) ? $mrs->tanggal_start_sewa : ($v ? $v->tanggal_start_sewa : null));
            $endSewaRaw = ($v && !empty($v->latest_end_sewa))
                ? $v->latest_end_sewa
                : (($mrs && !empty($mrs->tanggal_end_sewa)) ? $mrs->tanggal_end_sewa : null);

            $kmStartSewa = null;
            if ($v && $v->latest_km_start_sewa !== null) {
                $kmStartSewa = (int) $v->latest_km_start_sewa;
            } elseif ($mrs && $mrs->km_start_sewa !== null) {
                $kmStartSewa = (int) $mrs->km_start_sewa;
            } elseif ($v && $v->km_start_sewa !== null) {
                $kmStartSewa = (int) $v->km_start_sewa;
            }

            $lastKm = ($v && $v->last_km !== null) ? (int) $v->last_km : null;
            $lastKmDateDisplay = $this->safeParseDate($v ? $v->last_km_update_date : null, 'd-m-Y', '-');

            $txCount = (int) ($stat->tx_count ?? 0);
            $dpp = (float) ($stat->total_cost ?? 0);
            $ppn = (float) ($stat->total_tax ?? 0);
            $grand = $dpp + $ppn;

            $rows[] = [
                'input_plate' => $rawPlate,
                'exists' => $v !== null,
                'lot_serial' => $lotSerial,
                'internal_reference' => $chassis,
                'product' => $product,
                'tahun_mobil' => $tahun,
                'tanggal_penyerahan_display' => $penyerahanFormatted,
                'tanggal_penyerahan_is_fallback' => $isPenyerahanFallback,
                'customer_latest' => $customerLatest,
                'sales_team' => $salesTeam,
                'lokasi_pemakaian' => $lokasiPemakaian,
                'tgl_start_sewa_display' => $this->safeParseDate($startSewaRaw, 'd-m-Y', '-'),
                'tgl_end_sewa_display' => $this->safeParseDate($endSewaRaw, 'd-m-Y', '-'),
                'km_start_sewa' => $kmStartSewa,
                'km_start_sewa_formatted' => $kmStartSewa !== null ? number_format($kmStartSewa, 0, ',', '.') : '-',
                'last_km' => $lastKm,
                'last_km_formatted' => $lastKm !== null ? number_format($lastKm, 0, ',', '.') : '-',
                'tanggal_last_km_display' => $lastKmDateDisplay,
                'transaction_count' => $txCount,
                'total_cost' => $dpp,
                'total_cost_formatted' => 'Rp ' . number_format($dpp, 0, ',', '.'),
                'total_tax' => $ppn,
                'total_tax_formatted' => 'Rp ' . number_format($ppn, 0, ',', '.'),
                'grand_total' => $grand,
                'grand_total_formatted' => 'Rp ' . number_format($grand, 0, ',', '.'),
            ];
        }

        return $rows;
    }

    /**
     * Display the Batch SVC (Model & Kendaraan) Export UI.
     */
    public function index()
    {
        return view('batch-export-product');
    }

    /**
     * Return preview metrics for either 'model' mode or 'nopol' mode.
     */
    public function preview(Request $request)
    {
        $mode = $request->input('mode', 'model') === 'nopol' ? 'nopol' : 'model';
        $start = $request->input('start_date');
        $end = $request->input('end_date');

        if ($mode === 'nopol') {
            $plates = $this->parsePlates($request->input('nomor_polisi'));
            if (empty($plates)) {
                return response()->json([
                    'success' => true,
                    'mode' => 'nopol',
                    'vehicles' => [],
                    'models' => [],
                    'totalModels' => 0,
                    'totalVehicles' => 0,
                    'totalVehiclesWithJobs' => 0,
                    'totalTransactions' => 0,
                    'subtotalCost' => 0.0,
                    'subtotalCostFormatted' => 'Rp 0',
                    'totalTax' => 0.0,
                    'totalTaxFormatted' => 'Rp 0',
                    'grandTotal' => 0.0,
                    'grandTotalFormatted' => 'Rp 0',
                ]);
            }

            $profileRows = $this->buildVehicleProfileRows($plates, $start, $end);
            $subtotalCost = 0.0;
            $totalTax = 0.0;
            $grandTotal = 0.0;
            $totalTransactions = 0;
            $vehiclesWithJobs = 0;

            foreach ($profileRows as $r) {
                $subtotalCost += $r['total_cost'];
                $totalTax += $r['total_tax'];
                $grandTotal += $r['grand_total'];
                $totalTransactions += $r['transaction_count'];
                if ($r['transaction_count'] > 0) {
                    $vehiclesWithJobs++;
                }
            }

            return response()->json([
                'success' => true,
                'mode' => 'nopol',
                'vehicles' => $profileRows,
                'models' => [],
                'totalModels' => 0,
                'totalVehicles' => count($profileRows),
                'totalVehiclesWithJobs' => $vehiclesWithJobs,
                'totalTransactions' => $totalTransactions,
                'subtotalCost' => $subtotalCost,
                'subtotalCostFormatted' => 'Rp ' . number_format($subtotalCost, 0, ',', '.'),
                'totalTax' => $totalTax,
                'totalTaxFormatted' => 'Rp ' . number_format($totalTax, 0, ',', '.'),
                'grandTotal' => $grandTotal,
                'grandTotalFormatted' => 'Rp ' . number_format($grandTotal, 0, ',', '.'),
            ]);
        }

        // Default Mode: By Model / Produk Mobil (preserved 1:1)
        $models = $this->parseModels($request->input('models'));

        if (empty($models)) {
            return response()->json([
                'success' => true,
                'mode' => 'model',
                'models' => [],
                'vehicles' => [],
                'totalModels' => 0,
                'totalVehicles' => 0,
                'totalVehiclesWithJobs' => 0,
                'totalTransactions' => 0,
                'subtotalCost' => 0,
                'subtotalCostFormatted' => 'Rp 0',
                'grandTotal' => 0,
                'grandTotalFormatted' => 'Rp 0',
                'totalTax' => 0,
                'totalTaxFormatted' => 'Rp 0'
            ]);
        }

        $vehicles = Mobil::whereIn('model', $models)->get();
        $chassisList = $vehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

        $query = Htransaksi::with(['mobil', 'supplier'])
            ->whereIn('nomor_chassis', $chassisList);

        if ($start && $end) {
            $query->whereBetween('tanggal_job', [$start, $end]);
        } elseif ($start) {
            $query->where('tanggal_job', '>=', $start);
        } elseif ($end) {
            $query->where('tanggal_job', '<=', $end);
        }

        $transactions = $query->get();

        $modelStats = [];
        $subtotalCost = 0;
        $totalTax = 0;
        $grandTotal = 0;

        foreach ($models as $modelName) {
            $mVehicles = $vehicles->filter(fn ($v) => $v->model === $modelName);
            $mChassis = $mVehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

            $mTx = $transactions->filter(fn ($t) => in_array($t->nomor_chassis, $mChassis));

            $mCost = (float) $mTx->sum('harga_total');
            $mTaxAmount = (float) $mTx->sum('harga_pajak');
            $mGrand = $mCost + $mTaxAmount;

            $mTxVehicles = $mTx->pluck('nomor_chassis')->filter()->unique()->toArray();

            $modelStats[] = [
                'model' => $modelName,
                'exists' => count($mChassis) > 0,
                'vehicle_count' => count($mChassis),
                'vehicles_with_jobs' => count($mTxVehicles),
                'transaction_count' => $mTx->count(),
                'total_cost' => $mCost,
                'total_cost_formatted' => 'Rp ' . number_format($mCost, 0, ',', '.'),
                'total_tax' => $mTaxAmount,
                'total_tax_formatted' => 'Rp ' . number_format($mTaxAmount, 0, ',', '.'),
                'grand_total' => $mGrand,
                'grand_total_formatted' => 'Rp ' . number_format($mGrand, 0, ',', '.'),
                'sample_plates' => $mVehicles->pluck('nomor_polisi')->filter()->unique()->take(5)->implode(', ')
            ];

            $subtotalCost += $mCost;
            $totalTax += $mTaxAmount;
            $grandTotal += $mGrand;
        }

        return response()->json([
            'success' => true,
            'mode' => 'model',
            'models' => $modelStats,
            'vehicles' => [],
            'totalModels' => count($models),
            'totalVehicles' => count($chassisList),
            'totalVehiclesWithJobs' => $transactions->pluck('nomor_chassis')->filter()->unique()->count(),
            'totalTransactions' => $transactions->count(),
            'subtotalCost' => (float) $subtotalCost,
            'subtotalCostFormatted' => 'Rp ' . number_format($subtotalCost, 0, ',', '.'),
            'totalTax' => (float) $totalTax,
            'totalTaxFormatted' => 'Rp ' . number_format($totalTax, 0, ',', '.'),
            'grandTotal' => (float) $grandTotal,
            'grandTotalFormatted' => 'Rp ' . number_format($grandTotal, 0, ',', '.')
        ]);
    }

    /**
     * Build a clean, descriptive dynamic export filename matching selection & date range.
     */
    private function buildDynamicFilename(string $prefix, string $mode, array $models, array $plates, ?string $start, ?string $end, string $ext): string
    {
        $sanitize = function (string $s): string {
            $s = preg_replace('/[^A-Za-z0-9]+/', '_', trim($s));
            return trim((string) $s, '_');
        };

        $parts = [$prefix];

        if ($mode === 'nopol') {
            $cleanPlates = array_values(array_unique(array_filter(array_map(
                fn ($p) => $this->normalizePlate((string) $p),
                $plates
            ))));
            $count = count($cleanPlates);
            if ($count === 1) {
                $parts[] = $cleanPlates[0];
            } elseif ($count > 1 && $count <= 3) {
                $parts[] = implode('_', $cleanPlates);
            } else {
                $parts[] = $count . '_Vehicles';
            }
        } else {
            $count = count($models);
            if ($count === 1) {
                // Prefer bracket code e.g. [DHT-GMAXMB13-MT-B] -> DHT_GMAXMB13_MT_B, else truncated model name
                if (preg_match('/^\[([^\]]+)\]/', $models[0], $m)) {
                    $parts[] = $sanitize($m[1]);
                } else {
                    $parts[] = mb_substr($sanitize($models[0]), 0, 32, 'UTF-8');
                }
            } else {
                $parts[] = $count . '_Models';
            }
        }

        if ($start && $end) {
            $parts[] = $this->safeParseDate($start, 'd-m-Y', $start) . '_to_' . $this->safeParseDate($end, 'd-m-Y', $end);
        } elseif ($start) {
            $parts[] = 'from_' . $this->safeParseDate($start, 'd-m-Y', $start);
        } elseif ($end) {
            $parts[] = 'until_' . $this->safeParseDate($end, 'd-m-Y', $end);
        } else {
            $parts[] = date('Ymd');
        }

        return implode('_', array_filter($parts)) . '.' . ltrim($ext, '.');
    }

    /**
     * Download Batch SVC export (supports both 'model' mode and 'nopol' mode).
     */
    public function download(Request $request)
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $mode = $request->input('mode', 'model') === 'nopol' ? 'nopol' : 'model';
        $models = $this->parseModels($request->input('models'));
        $plates = $this->parsePlates($request->input('nomor_polisi'));
        $start = $request->input('start_date');
        $end = $request->input('end_date');
        $format = $request->input('format', 'xlsx');
        $withTanggalUpdate = $request->boolean('with_tanggal_update', false);
        $type = $request->input('type', 'detail');

        if ($mode === 'nopol' && empty($plates)) {
            return response()->json(['error' => 'Pilih minimal satu nomor polisi.'], 400);
        }
        if ($mode === 'model' && empty($models)) {
            return response()->json(['error' => 'Pilih minimal satu model / produk mobil.'], 400);
        }

        // 1. NEW: 12-Column Vehicle Profile + All-Customer Maintenance Cost Export (works for BOTH modes!)
        if ($type === 'vehicle_profile' || ($mode === 'nopol' && $type === 'summary')) {
            try {
                if ($mode === 'model') {
                    $targetPlates = Mobil::whereIn('model', $models)
                        ->orderBy('model')
                        ->orderBy('nomor_polisi')
                        ->pluck('nomor_polisi')
                        ->filter(fn ($p) => trim((string) $p) !== '')
                        ->unique()
                        ->values()
                        ->all();
                } else {
                    $targetPlates = $plates;
                }

                $profileRows = $this->buildVehicleProfileRows($targetPlates, $start, $end);

                if ($format === 'xlsx' || $format === 'csv') {
                    $exportClass = new \App\Exports\BatchSvcVehicleProfileExport($profileRows);
                    $ext = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;
                    $filename = $this->buildDynamicFilename('Batch_SVC_Profile', $mode, $models, $targetPlates, $start, $end, $format);
                    return \Maatwebsite\Excel\Facades\Excel::download($exportClass, $filename, $ext);
                }

                // JSON payload for client-side PDF generation
                $overallDpp = array_sum(array_column($profileRows, 'total_cost'));
                $overallPpn = array_sum(array_column($profileRows, 'total_tax'));
                $overallGrand = array_sum(array_column($profileRows, 'grand_total'));
                $totalJobs = array_sum(array_column($profileRows, 'transaction_count'));

                return response()->json([
                    'success' => true,
                    'mode' => $mode,
                    'profileRows' => $profileRows,
                    'totalVehicles' => count($profileRows),
                    'totalJobs' => $totalJobs,
                    'overallCost' => (float) $overallDpp,
                    'overallCostFormatted' => 'Rp ' . number_format($overallDpp, 0, ',', '.'),
                    'overallTax' => (float) $overallPpn,
                    'overallTaxFormatted' => 'Rp ' . number_format($overallPpn, 0, ',', '.'),
                    'overallGrand' => (float) $overallGrand,
                    'overallGrandFormatted' => 'Rp ' . number_format($overallGrand, 0, ',', '.'),
                    'startDate' => $start ? $this->safeParseDate($start, 'd-m-Y', null) : null,
                    'endDate' => $end ? $this->safeParseDate($end, 'd-m-Y', null) : null,
                    'generatedAt' => date('d-m-Y H:i:s'),
                    'suggestedFilename' => $this->buildDynamicFilename('Batch_SVC_Profile', $mode, $models, $targetPlates, $start, $end, 'pdf'),
                ]);
            } catch (\Exception $e) {
                Log::error("Batch SVC Vehicle Profile Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
            }
        }

        // 2. Matrix Analisis Item (works for BOTH modes!)
        if ($type === 'matrix') {
            try {
                $exportClass = $mode === 'nopol'
                    ? new \App\Exports\BatchProductModelCostMatrixExport([], $start, $end, $plates)
                    : new \App\Exports\BatchProductModelCostMatrixExport($models, $start, $end);
                $ext = \Maatwebsite\Excel\Excel::XLSX;
                $filename = $this->buildDynamicFilename('Batch_SVC_Matrix', $mode, $models, $plates, $start, $end, 'xlsx');
                return \Maatwebsite\Excel\Facades\Excel::download($exportClass, $filename, $ext);
            } catch (\Exception $e) {
                Log::error("Batch SVC Cost Matrix Excel Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
            }
        }

        // 3. Model Summary (model mode)
        if ($type === 'summary') {
            if ($format === 'xlsx' || $format === 'csv') {
                try {
                    $exportClass = new \App\Exports\BatchProductModelSummaryExport($models, $start, $end);
                    $ext = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;
                    $filename = $this->buildDynamicFilename('Batch_SVC_Summary', $mode, $models, $plates, $start, $end, $format);
                    return \Maatwebsite\Excel\Facades\Excel::download($exportClass, $filename, $ext);
                } catch (\Exception $e) {
                    Log::error("Batch Model Summary Excel Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                    return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
                }
            }

            if ($format === 'json') {
                try {
                    $vehicles = Mobil::whereIn('model', $models)->get();
                    $chassisList = $vehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

                    $query = Htransaksi::with(['mobil'])
                        ->whereIn('nomor_chassis', $chassisList);

                    if ($start && $end) {
                        $query->whereBetween('tanggal_job', [$start, $end]);
                    } elseif ($start) {
                        $query->where('tanggal_job', '>=', $start);
                    } elseif ($end) {
                        $query->where('tanggal_job', '<=', $end);
                    }

                    $transactions = $query->get();

                    $rows = [];
                    $totalVehicles = 0;
                    $totalJobs = 0;
                    $overallCost = 0;
                    $overallTax = 0;
                    $overallGrand = 0;

                    foreach ($models as $modelName) {
                        $mVehicles = $vehicles->filter(fn ($v) => $v->model === $modelName);
                        $mChassis = $mVehicles->pluck('nomor_chassis')->filter()->unique()->toArray();
                        $mTx = $transactions->filter(fn ($t) => in_array($t->nomor_chassis, $mChassis));

                        $vCount = count($mChassis);
                        $mCost = (float) $mTx->sum('harga_total');
                        $mTax = (float) $mTx->sum('harga_pajak');
                        $mGrand = $mCost + $mTax;
                        $mJobCount = $mTx->count();

                        $totalVehicles += $vCount;
                        $totalJobs += $mJobCount;
                        $overallCost += $mCost;
                        $overallTax += $mTax;
                        $overallGrand += $mGrand;

                        $rows[] = [
                            'model' => $modelName,
                            'vehicle_count' => $vCount,
                            'job_count' => $mJobCount,
                            'cost' => $mCost,
                            'cost_formatted' => number_format($mCost, 0, ',', '.'),
                            'tax' => $mTax,
                            'tax_formatted' => number_format($mTax, 0, ',', '.'),
                            'grand_total' => $mGrand,
                            'grand_total_formatted' => number_format($mGrand, 0, ',', '.'),
                        ];
                    }

                    return response()->json([
                        'success' => true,
                        'summaryRows' => $rows,
                        'totalModels' => count($models),
                        'totalVehicles' => $totalVehicles,
                        'totalJobs' => $totalJobs,
                        'overallCost' => $overallCost,
                        'overallCostFormatted' => 'Rp ' . number_format($overallCost, 0, ',', '.'),
                        'overallTax' => $overallTax,
                        'overallTaxFormatted' => 'Rp ' . number_format($overallTax, 0, ',', '.'),
                        'overallGrand' => $overallGrand,
                        'overallGrandFormatted' => 'Rp ' . number_format($overallGrand, 0, ',', '.'),
                        'startDate' => $start ? Carbon::parse($start)->format('d-m-Y') : null,
                        'endDate' => $end ? Carbon::parse($end)->format('d-m-Y') : null,
                        'generatedAt' => date('d-m-Y H:i:s'),
                        'suggestedFilename' => $this->buildDynamicFilename('Batch_SVC_Summary', $mode, $models, $plates, $start, $end, 'pdf'),
                    ]);
                } catch (\Exception $e) {
                    Log::error("Batch Model Summary JSON Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                    return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
                }
            }
        }

        // 4. Detailed Transactions Export (works for BOTH modes!)
        if ($mode === 'nopol') {
            $resolved = $this->resolveVehiclesByPlates($plates);
            $vehicles = collect(array_values($resolved['bestByPlate']));
            $chassisList = $resolved['allChassis'];
            $derivedModels = $vehicles->pluck('model')->filter()->unique()->values()->all();
        } else {
            $vehicles = Mobil::whereIn('model', $models)->get();
            $chassisList = $vehicles->pluck('nomor_chassis')->filter()->unique()->toArray();
            $derivedModels = $models;
        }

        $query = Htransaksi::with(['mobil', 'supplier', 'dtransaksi'])
            ->whereIn('nomor_chassis', $chassisList);

        if ($mode === 'nopol') {
            $query->closed();
        }

        if ($start && $end) {
            $query->whereBetween('tanggal_job', [$start, $end]);
        } elseif ($start) {
            $query->where('tanggal_job', '>=', $start);
        } elseif ($end) {
            $query->where('tanggal_job', '<=', $end);
        }

        $query->orderBy('tanggal_job', 'desc');

        if ($format === 'xlsx' || $format === 'csv') {
            try {
                $exportClass = new \App\Exports\BatchProductModelTransactionsExport($query, $derivedModels, $withTanggalUpdate);
                $ext = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;
                $filename = $this->buildDynamicFilename('Batch_SVC_Detail', $mode, $models, $plates, $start, $end, $format);
                return \Maatwebsite\Excel\Facades\Excel::download($exportClass, $filename, $ext);
            } catch (\Exception $e) {
                Log::error("Batch SVC Detail Excel Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
            }
        }

        // Detailed JSON format for Client-Side PDF Generation (pdfMake)
        $transactions = $query->get();

        $modelsData = [];
        $overallTotalCost = 0;
        $overallTotalTax = 0;
        $overallGrandTotal = 0;

        if ($mode === 'nopol') {
            $resolved = $this->resolveVehiclesByPlates($plates);
            foreach ($plates as $rawPlate) {
                $cleanKey = $this->normalizePlate((string) $rawPlate);
                $v = $resolved['bestByPlate'][$cleanKey] ?? null;
                $pChassis = $resolved['chassisByPlate'][$cleanKey] ?? [];
                $plateTx = $transactions->filter(fn ($t) => in_array(trim((string) $t->nomor_chassis), $pChassis, true));

                $mCost = (float) $plateTx->sum('harga_total');
                $mTax = (float) $plateTx->sum('harga_pajak');
                $mGrand = $mCost + $mTax;

                $overallTotalCost += $mCost;
                $overallTotalTax += $mTax;
                $overallGrandTotal += $mGrand;

                $jobsList = $this->formatJobsForPdf($plateTx);
                $label = ($v ? ($v->nomor_polisi ?: $rawPlate) : $rawPlate) . ($v && $v->model ? ' — ' . $v->model : '');

                $modelsData[] = [
                    'model' => $label,
                    'vehicle_count' => $v ? 1 : 0,
                    'job_count' => count($jobsList),
                    'cost' => $mCost,
                    'cost_formatted' => 'Rp ' . number_format($mCost, 0, ',', '.'),
                    'tax' => $mTax,
                    'tax_formatted' => 'Rp ' . number_format($mTax, 0, ',', '.'),
                    'grand_total' => $mGrand,
                    'grand_total_formatted' => 'Rp ' . number_format($mGrand, 0, ',', '.'),
                    'jobs' => $jobsList,
                ];
            }
        } else {
            foreach ($models as $modelName) {
                $mSubsetVehicles = $vehicles->filter(fn ($v) => $v->model === $modelName);
                $mChassis = $mSubsetVehicles->pluck('nomor_chassis')->filter()->unique()->toArray();
                $modelTransactions = $transactions->filter(fn ($t) => in_array($t->nomor_chassis, $mChassis));

                $mCost = (float) $modelTransactions->sum('harga_total');
                $mTax = (float) $modelTransactions->sum('harga_pajak');
                $mGrand = $mCost + $mTax;

                $overallTotalCost += $mCost;
                $overallTotalTax += $mTax;
                $overallGrandTotal += $mGrand;

                $jobsList = $this->formatJobsForPdf($modelTransactions);

                $modelsData[] = [
                    'model' => $modelName,
                    'vehicle_count' => count($mChassis),
                    'job_count' => count($jobsList),
                    'cost' => $mCost,
                    'cost_formatted' => 'Rp ' . number_format($mCost, 0, ',', '.'),
                    'tax' => $mTax,
                    'tax_formatted' => 'Rp ' . number_format($mTax, 0, ',', '.'),
                    'grand_total' => $mGrand,
                    'grand_total_formatted' => 'Rp ' . number_format($mGrand, 0, ',', '.'),
                    'jobs' => $jobsList,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'mode' => $mode,
            'modelsData' => $modelsData,
            'totalModels' => count($derivedModels),
            'totalVehicles' => $vehicles->count(),
            'totalTransactions' => $transactions->count(),
            'overallCost' => $overallTotalCost,
            'overallCostFormatted' => 'Rp ' . number_format($overallTotalCost, 0, ',', '.'),
            'overallTax' => $overallTotalTax,
            'overallTaxFormatted' => 'Rp ' . number_format($overallTotalTax, 0, ',', '.'),
            'overallGrand' => $overallGrandTotal,
            'overallGrandFormatted' => 'Rp ' . number_format($overallGrandTotal, 0, ',', '.'),
            'startDate' => $start ? Carbon::parse($start)->format('d-m-Y') : null,
            'endDate' => $end ? Carbon::parse($end)->format('d-m-Y') : null,
            'generatedAt' => date('d-m-Y H:i:s'),
            'suggestedFilename' => $this->buildDynamicFilename('Batch_SVC_Detail', $mode, $models, $plates, $start, $end, 'pdf'),
            'suggestedFilenameNoPrice' => $this->buildDynamicFilename('Batch_SVC_Detail_NoPrice', $mode, $models, $plates, $start, $end, 'pdf'),
        ]);
    }

    private function formatJobsForPdf(Collection $txCollection): array
    {
        $jobsList = [];
        foreach ($txCollection as $tx) {
            $items = [];
            if ($tx->dtransaksi && $tx->dtransaksi->count() > 0) {
                foreach ($tx->dtransaksi as $det) {
                    $items[] = [
                        'product' => $det->product ?? '-',
                        'deskripsi' => $det->deskripsi ?? '-',
                        'jumlah' => $det->jumlah ?? 1,
                        'harga' => (float) ($det->harga ?? 0),
                        'harga_formatted' => number_format((float) ($det->harga ?? 0), 0, ',', '.'),
                    ];
                }
            }

            $jobsList[] = [
                'nomor_job' => $tx->nomor_job ?? '-',
                'tanggal_job' => $this->safeParseDate($tx->tanggal_job, 'd-m-Y', ''),
                'nomor_polisi' => $tx->mobil->nomor_polisi ?? '-',
                'nomor_chassis' => $tx->nomor_chassis ?? '-',
                'posisi_km' => $tx->posisi_km ?? '-',
                'tipe' => $tx->is_internal ? 'Internal' : 'External',
                'supplier' => ($tx->supplier->kode_supplier ?? '-') . ' - ' . ($tx->supplier->nama_supplier ?? '-'),
                'harga_total' => (float) ($tx->harga_total ?? 0),
                'harga_total_formatted' => number_format((float) ($tx->harga_total ?? 0), 0, ',', '.'),
                'harga_pajak' => (float) ($tx->harga_pajak ?? 0),
                'harga_pajak_formatted' => number_format((float) ($tx->harga_pajak ?? 0), 0, ',', '.'),
                'grand_total' => (float) (($tx->harga_total ?? 0) + ($tx->harga_pajak ?? 0)),
                'grand_total_formatted' => number_format((float) (($tx->harga_total ?? 0) + ($tx->harga_pajak ?? 0)), 0, ',', '.'),
                'items' => $items,
            ];
        }
        return $jobsList;
    }
}
