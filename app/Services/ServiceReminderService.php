<?php

namespace App\Services;

use App\Models\Htransaksi;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ServiceReminderService
{
    public const DEFAULT_INTERVAL_KM = 10000;
    public const DEFAULT_INTERVAL_MONTHS = 6;
    public const DUE_SOON_DAYS = 30;

    /**
     * Build complete filtered Reminder Service dataset using Pak Lutfi's exact utilization formula:
     *   Utilisasi (km/bln)     = (30 * (Last KM - KM Start Sewa)) / (Tgl Last KM - Tgl Start Sewa)
     *   Reminder Service (bln) = MIN(Interval Bln, MAX(1, FLOOR(Interval KM / Utilisasi)))
     *   Tgl Next Reminder      = Tgl Last JO Maintenance (fallback Tgl Start Sewa / Penyerahan) + Reminder Service (bln)
     *
     * Default scope ('active') shows ONLY SDP-owned active fleet units (excludes Vendor Rent, Sold/Disposed, & Temp lots).
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   rows: array<int, array<string, mixed>>,
     *   kpis: array<string, int>,
     *   locations: array<int, string>,
     *   customers: array<int, string>,
     *   models: array<int, string>
     * }
     */
    public function buildDataset(array $filters = []): array
    {
        $scope = (string) ($filters['scope'] ?? 'active');
        $cacheKey = 'maintenance_service_reminder_base_v2:' . $scope . ':' . Carbon::today()->format('Y-m-d');

        $base = Cache::remember($cacheKey, 60, function () use ($scope): array {
            return $this->computeBaseDataset($scope);
        });

        $computed = $base['computed'];
        $locations = $base['locations'];
        $customers = $base['customers'];
        $models = $base['models'];

        $statusFilter = strtolower(trim((string) ($filters['status'] ?? '')));
        $lokasiFilter = trim((string) ($filters['lokasi_unit'] ?? ''));
        $customerFilter = trim((string) ($filters['customer'] ?? ''));
        $modelFilter = trim((string) ($filters['model'] ?? ''));
        $monthsFilter = trim((string) ($filters['reminder_months'] ?? ''));
        $dueFrom = $this->cleanDate($filters['due_from'] ?? null);
        $dueTo = $this->cleanDate($filters['due_to'] ?? null);
        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $platesFilter = self::parsePlatesList($filters['plates'] ?? []);
        $platesSet = !empty($platesFilter) ? array_flip($platesFilter) : null;

        $filtered = [];
        $kpis = [
            'total' => 0,
            'overdue' => 0,
            'due_soon' => 0,
            'scheduled' => 0,
            'incomplete' => 0,
        ];

        foreach ($computed as $row) {
            if ($platesSet !== null && !isset($platesSet[$row['nopol_norm']])) {
                continue;
            }
            if ($lokasiFilter !== '' && strcasecmp($row['lokasi_unit'], $lokasiFilter) !== 0) {
                continue;
            }
            if ($customerFilter !== '' && strcasecmp($row['customer_latest'], $customerFilter) !== 0) {
                continue;
            }
            if ($modelFilter !== '' && strcasecmp($row['model'], $modelFilter) !== 0) {
                continue;
            }
            if ($monthsFilter !== '' && (string) $row['reminder_service_months'] !== $monthsFilter) {
                continue;
            }
            if ($dueFrom !== null && ($row['next_service_date'] === null || $row['next_service_date'] < $dueFrom)) {
                continue;
            }
            if ($dueTo !== null && ($row['next_service_date'] === null || $row['next_service_date'] > $dueTo)) {
                continue;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' | ', [
                    $row['nomor_polisi'],
                    $row['nopol_norm'],
                    $row['nomor_chassis'],
                    $row['model'],
                    $row['customer_latest'],
                    $row['user_name'],
                    $row['user_contact'],
                    $row['lokasi_unit'],
                    (string) ($row['last_service_jo'] ?? ''),
                ]));
                if (!str_contains($haystack, $search)) {
                    continue;
                }
            }

            $kpis['total']++;
            $kpis[$row['status']] = ($kpis[$row['status']] ?? 0) + 1;

            if ($statusFilter !== '' && $statusFilter !== 'all' && $row['status'] !== $statusFilter) {
                continue;
            }

            $filtered[] = $row;
        }

        $sortCol = (string) ($filters['sort_col'] ?? 'next_service_date');
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'asc')) === 'desc' ? -1 : 1;

        usort($filtered, static function (array $a, array $b) use ($sortCol, $sortDir): int {
            $va = $a[$sortCol] ?? null;
            $vb = $b[$sortCol] ?? null;

            if ($va === null && $vb === null) {
                return strcmp($a['nomor_polisi'], $b['nomor_polisi']);
            }
            if ($va === null) {
                return 1;
            }
            if ($vb === null) {
                return -1;
            }

            if (is_numeric($va) && is_numeric($vb)) {
                $cmp = ((float) $va) <=> ((float) $vb);
            } else {
                $cmp = strcasecmp((string) $va, (string) $vb);
            }

            return $cmp !== 0 ? ($cmp * $sortDir) : strcmp($a['nomor_polisi'], $b['nomor_polisi']);
        });

        return [
            'rows' => $filtered,
            'kpis' => $kpis,
            'locations' => $locations,
            'customers' => $customers,
            'models' => $models,
        ];
    }

    /**
     * Parse raw multi-Nopol input (array or comma/newline/semicolon/space delimited string) into normalized uppercase plate keys.
     *
     * @param  mixed  $raw
     * @return array<int, string>
     */
    public static function parsePlatesList($raw): array
    {
        if (empty($raw)) {
            return [];
        }
        $tokens = is_array($raw)
            ? $raw
            : (preg_split('/[\r\n,;\t|]+/', (string) $raw) ?: []);

        $out = [];
        foreach ($tokens as $tok) {
            $trimmed = strtoupper(trim((string) $tok));
            if ($trimmed === '') {
                continue;
            }
            $clean = preg_replace('/[^A-Z0-9]/', '', $trimmed) ?? '';
            if (self::isValidIndonesianPlate($clean)) {
                $out[$clean] = true;
                continue;
            }
            // Fallback: handle space-separated compact plates on a single line (e.g. "B1755BDU B9396BXE")
            foreach (preg_split('/\s+/', $trimmed) ?: [] as $sub) {
                $subClean = preg_replace('/[^A-Z0-9]/', '', $sub) ?? '';
                if ($subClean !== '' && strlen($subClean) >= 4) {
                    $out[$subClean] = true;
                }
            }
        }

        return array_keys($out);
    }

    /**
     * Check whether a normalized plate looks like a real Indonesian vehicle plate (not a temp lot like 00280MHK...).
     */
    public static function isValidIndonesianPlate(string $plateNorm): bool
    {
        return preg_match('/^[A-Z]{1,2}\d{1,4}[A-Z]{0,3}$/', $plateNorm) === 1;
    }

    /**
     * @return array{
     *   computed: array<int, array<string, mixed>>,
     *   locations: array<int, string>,
     *   customers: array<int, string>,
     *   models: array<int, string>
     * }
     */
    private function computeBaseDataset(string $scope): array
    {
        $today = Carbon::today();
        $hasSyncedSdpFlags = DB::table('mobil')->where('is_active_sdp', 1)->exists();

        $mobQuery = DB::table('mobil')
            ->whereNotNull('nomor_polisi')
            ->where('nomor_polisi', '!=', '')
            ->whereNotNull('nomor_chassis')
            ->where('nomor_chassis', '!=', '');

        if ($scope !== 'all') {
            $mobQuery->where(function ($q) {
                $q->whereNull('is_vendor_rent')->orWhere('is_vendor_rent', 0);
            });

            if ($hasSyncedSdpFlags) {
                // Strictly Active SDP-owned units (Odoo stock.lot product_qty > 0 & is_vendor_rent = false)
                $mobQuery->where('is_active_sdp', 1);
            } else {
                // Fallback before first vehicle sync
                $mobQuery->where(function ($q) {
                    $q->whereNotNull('latest_start_sewa')
                        ->orWhereNotNull('tanggal_start_sewa')
                        ->orWhere('last_km', '>', 0);
                });
            }
        }

        $vehicles = $mobQuery->get([
            'id', 'nomor_polisi', 'nomor_chassis', 'model', 'tahun_pembuatan',
            'latest_customer', 'tanggal_penyerahan', 'tanggal_start_sewa', 'latest_start_sewa',
            'km_start_sewa', 'latest_km_start_sewa', 'last_km', 'last_km_update_date',
            'interval_service_km', 'interval_service_months', 'user_name', 'user_contact',
            'lokasi_unit', 'lokasi_pemakaian', 'is_vendor_rent', 'is_active_sdp',
        ]);

        $lastMaintByChassis = $this->loadLatestMaintenanceJobsByChassis();

        $bestByPlate = [];
        foreach ($vehicles as $v) {
            $plateKey = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $v->nomor_polisi) ?? '');
            if ($plateKey === '') {
                continue;
            }
            if ($scope !== 'all' && !self::isValidIndonesianPlate($plateKey)) {
                continue;
            }
            if (!isset($bestByPlate[$plateKey])) {
                $bestByPlate[$plateKey] = $v;
                continue;
            }
            $prev = $bestByPlate[$plateKey];
            $prevScore = (!empty($prev->is_active_sdp) ? 8 : 0) + (!empty($prev->latest_start_sewa) ? 4 : 0) + ((int) ($prev->last_km ?? 0) > 0 ? 2 : 0) + (!empty($prev->interval_service_km) ? 1 : 0);
            $currScore = (!empty($v->is_active_sdp) ? 8 : 0) + (!empty($v->latest_start_sewa) ? 4 : 0) + ((int) ($v->last_km ?? 0) > 0 ? 2 : 0) + (!empty($v->interval_service_km) ? 1 : 0);
            if ($currScore > $prevScore || ($currScore === $prevScore && (int) $v->id > (int) $prev->id)) {
                $bestByPlate[$plateKey] = $v;
            }
        }

        $allLocations = [];
        $allCustomers = [];
        $allModels = [];
        $computed = [];

        foreach ($bestByPlate as $plateKey => $v) {
            $chKey = strtoupper(preg_replace('/\s+/', '', (string) $v->nomor_chassis));
            $lokasi = trim((string) ($v->lokasi_unit ?: ''));
            $customer = trim((string) ($v->latest_customer ?: '-'));
            $model = trim((string) ($v->model ?: '-'));

            if ($lokasi !== '') {
                $allLocations[$lokasi] = true;
            }
            if ($customer !== '' && $customer !== '-') {
                $allCustomers[$customer] = true;
            }
            if ($model !== '' && $model !== '-') {
                $allModels[$model] = true;
            }

            $tglPenyerahan = $this->cleanDate($v->tanggal_penyerahan);
            $tglStartSewa = $this->cleanDate($v->latest_start_sewa) ?? $this->cleanDate($v->tanggal_start_sewa);
            $kmStartSewa = $v->latest_km_start_sewa !== null
                ? (int) $v->latest_km_start_sewa
                : ($v->km_start_sewa !== null ? (int) $v->km_start_sewa : null);
            $lastKm = $v->last_km !== null ? (int) $v->last_km : null;
            $tglLastKm = $this->cleanDate($v->last_km_update_date);

            $intervalKm = (!empty($v->interval_service_km) && (int) $v->interval_service_km > 0)
                ? (int) $v->interval_service_km
                : self::DEFAULT_INTERVAL_KM;
            $intervalBln = (!empty($v->interval_service_months) && (int) $v->interval_service_months > 0)
                ? (int) $v->interval_service_months
                : self::DEFAULT_INTERVAL_MONTHS;

            $utilisasiExact = null;
            $utilisasiDisplay = null;
            if ($tglStartSewa !== null && $tglLastKm !== null && $kmStartSewa !== null && $lastKm !== null) {
                $startCarbon = Carbon::parse($tglStartSewa);
                $lastKmCarbon = Carbon::parse($tglLastKm);
                $daysDiff = $startCarbon->diffInDays($lastKmCarbon, false);
                $kmDiff = $lastKm - $kmStartSewa;
                if ($daysDiff > 0 && $kmDiff > 0) {
                    $utilisasiExact = (30.0 * $kmDiff) / (float) $daysDiff;
                    $utilisasiDisplay = (int) round($utilisasiExact);
                }
            }

            if ($utilisasiExact !== null && $utilisasiExact > 0.0) {
                $rawMonths = (int) floor($intervalKm / $utilisasiExact);
                $reminderBln = min($intervalBln, max(1, $rawMonths));
                $reminderSource = 'utilisasi';
            } else {
                $reminderBln = $intervalBln;
                $reminderSource = 'default';
            }

            $lastMaint = $lastMaintByChassis[$chKey] ?? null;
            $lastServiceDate = $lastMaint['tanggal_job'] ?? null;
            $lastServiceJo = $lastMaint['nomor_job'] ?? null;
            $lastServiceKm = $lastMaint['posisi_km'] ?? null;

            if ($lastServiceDate !== null) {
                $baseDate = $lastServiceDate;
                $baseSource = 'JO Maintenance';
            } elseif ($tglStartSewa !== null) {
                $baseDate = $tglStartSewa;
                $baseSource = 'Start Sewa';
            } elseif ($tglPenyerahan !== null) {
                $baseDate = $tglPenyerahan;
                $baseSource = 'Penyerahan';
            } else {
                $baseDate = null;
                $baseSource = '-';
            }

            $nextServiceDate = null;
            $daysUntilDue = null;
            $status = 'incomplete';
            if ($baseDate !== null) {
                $nextCarbon = Carbon::parse($baseDate)->addMonthsNoOverflow($reminderBln);
                $nextServiceDate = $nextCarbon->format('Y-m-d');
                $daysUntilDue = (int) $today->diffInDays($nextCarbon, false);
                if ($daysUntilDue < 0) {
                    $status = 'overdue';
                } elseif ($daysUntilDue <= self::DUE_SOON_DAYS) {
                    $status = 'due_soon';
                } else {
                    $status = 'scheduled';
                }
            }

            $computed[] = [
                'nomor_polisi' => trim((string) $v->nomor_polisi),
                'nopol_norm' => $plateKey,
                'nomor_chassis' => trim((string) $v->nomor_chassis),
                'model' => $model,
                'customer_latest' => $customer,
                'tanggal_penyerahan' => $tglPenyerahan,
                'tanggal_start_sewa' => $tglStartSewa,
                'km_start_sewa' => $kmStartSewa,
                'last_km' => $lastKm,
                'tanggal_last_km' => $tglLastKm,
                'utilisasi_km_bln' => $utilisasiDisplay,
                'interval_service_km' => $intervalKm,
                'interval_service_months' => $intervalBln,
                'reminder_service_months' => $reminderBln,
                'reminder_source' => $reminderSource,
                'last_service_date' => $lastServiceDate,
                'last_service_jo' => $lastServiceJo,
                'last_service_km' => $lastServiceKm,
                'base_date' => $baseDate,
                'base_source' => $baseSource,
                'next_service_date' => $nextServiceDate,
                'days_until_due' => $daysUntilDue,
                'status' => $status,
                'user_name' => trim((string) ($v->user_name ?: '')),
                'user_contact' => trim((string) ($v->user_contact ?: '')),
                'lokasi_unit' => $lokasi,
                'is_vendor_rent' => !empty($v->is_vendor_rent),
                'is_active_sdp' => $v->is_active_sdp !== null ? (bool) $v->is_active_sdp : null,
            ];
        }

        $locations = array_keys($allLocations);
        sort($locations, SORT_NATURAL | SORT_FLAG_CASE);
        $customers = array_keys($allCustomers);
        sort($customers, SORT_NATURAL | SORT_FLAG_CASE);
        $models = array_keys($allModels);
        sort($models, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'computed' => $computed,
            'locations' => $locations,
            'customers' => $customers,
            'models' => $models,
        ];
    }

    /**
     * @return array<string, array{tanggal_job: string, nomor_job: string, posisi_km: int|null}>
     */
    private function loadLatestMaintenanceJobsByChassis(): array
    {
        $driver = DB::getDriverName();
        $baseQuery = Htransaksi::closed()
            ->whereNotNull('tanggal_job')
            ->where('tanggal_job', '!=', '0000-00-00')
            ->where(function ($q) use ($driver) {
                $q->whereRaw("LOWER(TRIM(COALESCE(nomor_sv, ''))) = 'maintenance'")
                    ->orWhereRaw("UPPER(TRIM(COALESCE(nomor_sv, ''))) = 'M'")
                    ->orWhereRaw("UPPER(TRIM(COALESCE(nomor_sv, ''))) = 'S'");

                if (in_array($driver, ['mysql', 'mariadb'], true)) {
                    $q->orWhereRaw("UPPER(TRIM(COALESCE(nomor_sv, ''))) REGEXP '^S[0-9]+$'")
                        ->orWhereRaw("TRIM(COALESCE(nomor_sv, '')) REGEXP '^[0-9]{5,6}$'");
                } else {
                    $q->orWhereRaw("UPPER(TRIM(COALESCE(nomor_sv, ''))) LIKE 'S%'");
                }
            });

        $latestByCh = [];

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = $baseQuery
                ->selectRaw("
                    UPPER(REPLACE(TRIM(nomor_chassis), ' ', '')) AS ch_key,
                    MAX(CONCAT(DATE_FORMAT(tanggal_job, '%Y-%m-%d'), '|', LPAD(id, 10, '0'), '|', TRIM(nomor_job), '|', COALESCE(posisi_km, ''))) AS latest_pack
                ")
                ->groupBy(DB::raw("UPPER(REPLACE(TRIM(nomor_chassis), ' ', ''))"))
                ->get();

            foreach ($rows as $row) {
                $ch = (string) ($row->ch_key ?? '');
                $pack = (string) ($row->latest_pack ?? '');
                if ($ch === '' || $pack === '') {
                    continue;
                }
                $parts = explode('|', $pack, 4);
                $dt = $this->cleanDate($parts[0] ?? null);
                if ($dt === null) {
                    continue;
                }
                $latestByCh[$ch] = [
                    'tanggal_job' => $dt,
                    'nomor_job' => trim((string) ($parts[2] ?? '')),
                    'posisi_km' => (isset($parts[3]) && $parts[3] !== '' && is_numeric($parts[3])) ? (int) $parts[3] : null,
                ];
            }

            return $latestByCh;
        }

        $rows = $baseQuery
            ->select(['nomor_chassis', 'nomor_job', 'tanggal_job', 'posisi_km'])
            ->orderByDesc('tanggal_job')
            ->orderByDesc('id')
            ->get();

        foreach ($rows as $row) {
            $ch = strtoupper(preg_replace('/\s+/', '', (string) $row->nomor_chassis));
            if ($ch === '' || isset($latestByCh[$ch])) {
                continue;
            }
            $dt = $this->cleanDate($row->tanggal_job);
            if ($dt === null) {
                continue;
            }
            $latestByCh[$ch] = [
                'tanggal_job' => $dt,
                'nomor_job' => trim((string) $row->nomor_job),
                'posisi_km' => is_numeric($row->posisi_km) ? (int) $row->posisi_km : null,
            ];
        }

        return $latestByCh;
    }

    private function cleanDate($value): ?string
    {
        if (empty($value)) {
            return null;
        }
        $str = trim((string) $value);
        if ($str === '' || str_starts_with($str, '0000-00-00')) {
            return null;
        }
        try {
            return Carbon::parse($str)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
