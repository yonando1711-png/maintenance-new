<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use App\Models\Mobil;
use App\Models\Htransaksi;

class BatchProductModelCostMatrixExport implements WithMultipleSheets
{
    protected $models;
    protected $startDate;
    protected $endDate;
    protected $plates;

    public function __construct(array $models = [], ?string $startDate = null, ?string $endDate = null, array $plates = [])
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);
        $this->models = $models;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->plates = $plates;
    }

    /**
     * Categorize an item / service line into granular item keys.
     */
    public static function categorizeLine(?string $desc, ?string $grp = '', bool $isHeaderAsr = false, ?string $note = ''): string
    {
        $d = strtolower($desc ?? '');
        $n = strtolower($note ?? '');
        $g = strtoupper(trim($grp ?? ''));

        // 1. Asuransi Mandiri / Insiden (Priority Isolation)
        if (
            $isHeaderAsr ||
            strpos($d, 'asuransi') !== false || strpos($d, 'klaim') !== false ||
            strpos($d, 'nilai or') !== false || strpos($n, 'asuransi') !== false ||
            strpos($d, 'aswata') !== false || strpos($d, 'bintang tlo') !== false
        ) {
            return 'asuransi';
        }

        // 2. Ban Luar & Roda
        if (
            strpos($d, 'ban luar') !== false || strpos($d, 'ban dlm') !== false || strpos($d, 'ban dalam') !== false ||
            strpos($d, 'spooring') !== false || strpos($d, 'balancing') !== false || strpos($d, 'tambal ban') !== false ||
            strpos($d, 'tire') !== false || strpos($d, 'tyre') !== false || strpos($d, 'maxmiler') !== false ||
            strpos($d, 'maxpro') !== false || strpos($d, 'gt radial') !== false || strpos($d, 'velg') !== false ||
            strpos($d, 'pentil') !== false || strpos($d, 'rotasi ban') !== false
        ) {
            return 'ban';
        }

        // 3. Aki / Accu / Battery (must precede AC regex to avoid 'accu' matching 'ac')
        if (
            strpos($d, 'accu') !== false || strpos($d, 'aki ') !== false || strpos($d, 'battery') !== false ||
            strpos($d, 'air aki') !== false || strpos($d, 'baterai') !== false
        ) {
            return 'aki';
        }

        // 4. SUB-KOLOM GRUP AC
        if (strpos($d, 'magnetic clutch') !== false || strpos($d, 'magnet clutch') !== false) {
            return 'ac_mag_clutch';
        }
        if (strpos($d, 'evaporator') !== false) {
            return 'ac_evaporator';
        }
        if (strpos($d, 'condensor') !== false || strpos($d, 'condenser') !== false || strpos($d, 'kondensor') !== false) {
            return 'ac_condensor';
        }
        if (strpos($d, 'freon') !== false) {
            return 'ac_freon';
        }
        if (strpos($d, 'expansion valve') !== false || strpos($d, 'expansi') !== false) {
            return 'ac_expansi';
        }
        if (strpos($d, 'compressor') !== false || strpos($d, 'kompresor') !== false) {
            return 'ac_compressor';
        }
        if (
            strpos($d, 'filter ac') !== false || strpos($d, 'filter kabin') !== false ||
            strpos($d, 'cabin filter') !== false || strpos($d, 'filter blower') !== false ||
            strpos($d, 'blower') !== false
        ) {
            return 'ac_filter';
        }
        if (strpos($d, 'service blower') !== false || strpos($d, 'service ac') !== false || strpos($d, 'servis ac') !== false || strpos($d, 'cuci ac') !== false) {
            return 'ac_service';
        }
        if (preg_match('/\b(ac|a\/c)\b/i', $d) || strpos($d, 'extra fan') !== false || strpos($d, 'ekstra fan') !== false) {
            return 'ac_service';
        }

        // 5. SUB-KOLOM GRUP KOPLING
        if (strpos($d, 'disc assy clutch') !== false || strpos($d, 'disc clutch') !== false || strpos($d, 'plat kopling') !== false || strpos($d, 'kampas kopling') !== false) {
            return 'kop_disc';
        }
        if (strpos($d, 'cover assy clutch') !== false || strpos($d, 'cover clutch') !== false || strpos($d, 'dekrup') !== false || strpos($d, 'matahari') !== false) {
            return 'kop_cover';
        }
        if (strpos($d, 'bearing assy clutch') !== false || strpos($d, 'release bearing') !== false || strpos($d, 'deklaher') !== false || strpos($d, 'laher kopling') !== false) {
            return 'kop_bearing';
        }
        if (strpos($d, 'cable assy clutch') !== false || strpos($d, 'cable clutch') !== false || strpos($d, 'kabel kopling') !== false) {
            return 'kop_cable';
        }
        if (strpos($d, 'disc clutch overhaul') !== false || strpos($d, 'jasa ganti kopling') !== false || strpos($d, 'overhaul kopling') !== false) {
            return 'kop_overhaul';
        }
        if (strpos($d, 'kopling') !== false || strpos($d, 'clutch') !== false || strpos($d, 'transmisi') !== false || strpos($d, 'gearbox') !== false || strpos($d, 'oli gardan') !== false || strpos($d, 'oli transmisi') !== false) {
            return 'kop_overhaul';
        }

        // 6. SUB-KOLOM GRUP REM
        if (strpos($d, 'brake shoe') !== false || strpos($d, 'kampas tromol') !== false || strpos($d, 'kanvas tromol') !== false) {
            return 'rem_shoe';
        }
        if (strpos($d, 'brake pad') !== false || strpos($d, 'kampas rem') !== false || strpos($d, 'kanvas rem') !== false || strpos($d, 'pad kit') !== false) {
            return 'rem_pad';
        }
        if (strpos($d, 'bubut disc') !== false || strpos($d, 'rematching') !== false || strpos($d, 'bubut rem') !== false || strpos($d, 'bubut rotor') !== false) {
            return 'rem_bubut';
        }
        if (strpos($d, 'disc brake') !== false || strpos($d, 'disc rotor') !== false || strpos($d, 'piringan rem') !== false) {
            return 'rem_disc';
        }
        if (strpos($d, 'tromol') !== false || strpos($d, 'drum brake') !== false) {
            return 'rem_tromol';
        }
        if (strpos($d, 'service rem') !== false || strpos($d, 'servis rem') !== false || strpos($d, 'brake') !== false || strpos($d, 'caliper') !== false || strpos($d, 'master rem') !== false || strpos($d, 'minyak rem') !== false) {
            return 'rem_service';
        }

        // 7. Suspensi & Kaki-kaki
        if (
            strpos($d, 'shock') !== false || strpos($d, 'tierod') !== false || strpos($d, 'tie rod') !== false ||
            strpos($d, 'ball joint') !== false || strpos($d, 'bushing') !== false || strpos($d, 'bearing roda') !== false ||
            strpos($d, 'wheel bearing') !== false || strpos($d, 'rack end') !== false || strpos($d, 'link stabilizer') !== false ||
            strpos($d, 'stabilizer') !== false || strpos($d, 'per daun') !== false || strpos($d, 'steering rack') !== false ||
            strpos($d, 'lower arm') !== false || strpos($d, 'upper arm') !== false
        ) {
            return 'suspensi';
        }

        // 8. Mesin & Pengapian
        if (
            strpos($d, 'spark plug') !== false || strpos($d, 'busi') !== false ||
            strpos($d, 'exhaust') !== false || strpos($d, 'knalpot') !== false ||
            strpos($d, 'radiator') !== false || strpos($d, 'water pump') !== false ||
            strpos($d, 'fan belt') !== false || strpos($d, 'timing belt') !== false ||
            strpos($d, 'gasket') !== false || strpos($d, 'cylinder') !== false ||
            strpos($d, 'koil') !== false || strpos($d, 'coil') !== false ||
            strpos($d, 'alternator') !== false || strpos($d, 'dinamo') !== false
        ) {
            return 'mesin';
        }

        // 9. Oli & Pelumas (Use word boundaries to avoid matching words like 'isolasi')
        $isFilter = (strpos($d, 'filter') !== false || strpos($d, 'saringan') !== false || strpos($d, 'elm') !== false);
        if (!$isFilter && (
            $g === 'O' || preg_match('/\b(oli|oil|pelumas|lubricant)\b/i', $d) ||
            strpos($d, 'tmo') !== false || strpos($d, 'shell helix') !== false ||
            strpos($d, 'fastron') !== false || strpos($d, 'meditran') !== false ||
            strpos($d, '10w') !== false || strpos($d, '5w') !== false || strpos($d, '15w') !== false || strpos($d, '20w') !== false
        )) {
            return 'oli';
        }

        // 10. Jasa Rutin
        if (
            $g === 'L' || strpos($d, 'jasa') !== false || strpos($d, 'service') !== false ||
            strpos($d, 'servis') !== false || strpos($d, 'ongkos') !== false || strpos($d, 'tune up') !== false ||
            preg_match('/^sr\s*\d+/i', $d) || strpos($d, 'berkala') !== false
        ) {
            return 'jasa';
        }

        // 11. Sparepart Lainnya
        return 'sparepart';
    }

    /**
     * Map category key to [Kategori Sistem, Nama Part / Item].
     */
    public static function getCategoryLabels(string $cat): array
    {
        $labels = [
            'ac_mag_clutch'  => ['Sistem AC & Pendingin', 'Magnetic Clutch'],
            'ac_evaporator'  => ['Sistem AC & Pendingin', 'Evaporator'],
            'ac_condensor'   => ['Sistem AC & Pendingin', 'Condensor / Kondensor'],
            'ac_freon'       => ['Sistem AC & Pendingin', 'Freon & Oli AC'],
            'ac_expansi'     => ['Sistem AC & Pendingin', 'Expansion Valve / Expansi'],
            'ac_compressor'  => ['Sistem AC & Pendingin', 'Compressor / Kompresor'],
            'ac_filter'      => ['Sistem AC & Pendingin', 'Filter AC / Kabin'],
            'ac_service'     => ['Sistem AC & Pendingin', 'Service AC & Blower'],
            'kop_disc'       => ['Sistem Kopling & Transmisi', 'Disc Clutch / Plat Kopling'],
            'kop_cover'      => ['Sistem Kopling & Transmisi', 'Cover Clutch / Dekrup'],
            'kop_bearing'    => ['Sistem Kopling & Transmisi', 'Release Bearing / Deklaher'],
            'kop_cable'      => ['Sistem Kopling & Transmisi', 'Cable Clutch / Kabel Kopling'],
            'kop_overhaul'   => ['Sistem Kopling & Transmisi', 'Jasa / Overhaul Kopling'],
            'rem_pad'        => ['Sistem Rem', 'Brake Pad / Kampas Rem'],
            'rem_shoe'       => ['Sistem Rem', 'Brake Shoe / Tromol Blkg'],
            'rem_disc'       => ['Sistem Rem', 'Disc Brake / Rotor'],
            'rem_tromol'     => ['Sistem Rem', 'Tromol / Drum Brake'],
            'rem_bubut'      => ['Sistem Rem', 'Bubut Disc / Rematching'],
            'rem_service'    => ['Sistem Rem', 'Service Rem'],
            'ban'            => ['Ban Luar & Roda', 'Ban & Roda'],
            'oli'            => ['Oli & Pelumas', 'Oli Mesin / Pelumas'],
            'aki'            => ['Aki / Accu', 'Aki / Battery'],
            'suspensi'       => ['Suspensi & Kaki-kaki', 'Suspensi / Kaki-kaki'],
            'mesin'          => ['Mesin & Pengapian', 'Mesin & Pengapian'],
            'jasa'           => ['Jasa / Service Rutin', 'Jasa Service Berkala'],
            'sparepart'      => ['Sparepart Lainnya', 'Sparepart Umum'],
            'asuransi'       => ['Asuransi Mandiri / Insiden', 'Klaim Insiden'],
        ];

        return $labels[$cat] ?? ['Sparepart Lainnya', 'Sparepart Umum'];
    }

    /**
     * Initial zero totals template for any bucket.
     */
    public static function initialTotals(): array
    {
        return [
            'jobs' => 0,
            // AC
            'ac_mag_clutch' => 0,
            'ac_evaporator' => 0,
            'ac_condensor' => 0,
            'ac_freon' => 0,
            'ac_expansi' => 0,
            'ac_compressor' => 0,
            'ac_filter' => 0,
            'ac_service' => 0,
            'subtotal_ac' => 0,
            // Kopling
            'kop_disc' => 0,
            'kop_cover' => 0,
            'kop_bearing' => 0,
            'kop_cable' => 0,
            'kop_overhaul' => 0,
            'subtotal_kopling' => 0,
            // Rem
            'rem_pad' => 0,
            'rem_shoe' => 0,
            'rem_disc' => 0,
            'rem_tromol' => 0,
            'rem_bubut' => 0,
            'rem_service' => 0,
            'subtotal_rem' => 0,
            // Other Routine
            'ban' => 0,
            'oli' => 0,
            'aki' => 0,
            'suspensi' => 0,
            'mesin' => 0,
            'jasa' => 0,
            'sparepart' => 0,
            // Asuransi & PPN
            'asuransi' => 0,
            'ppn' => 0
        ];
    }

    /**
     * Build the multi-sheet workbook with model-based grouping and detail level.
     */
    public function sheets(): array
    {
        if (empty($this->models) && empty($this->plates)) {
            return [
                new BatchProductMatrixModelSummarySheet(collect([])),
                new BatchProductMatrixDetailJobSheet([]),
                new BatchProductMatrixDetailVerticalSheet([]),
                new BatchProductMatrixGroupedVehicleYearSheet([]),
                new BatchProductMatrixGroupedVehicleLifetimeSheet([]),
                new BatchProductMatrixCustomerSummarySheet(collect([]))
            ];
        }

        // Fetch vehicles under selected models OR selected normalized plates
        if (!empty($this->plates)) {
            $cleanPlates = array_values(array_unique(array_filter(array_map(
                fn ($p) => strtoupper((string) preg_replace('/[\s\-]+/', '', trim((string) $p))),
                $this->plates
            ))));
            $placeholders = implode(',', array_fill(0, count($cleanPlates), '?'));
            $vehicles = Mobil::whereRaw(
                "REPLACE(REPLACE(UPPER(TRIM(nomor_polisi)), ' ', ''), '-', '') IN ({$placeholders})",
                $cleanPlates
            )->get()->keyBy('nomor_chassis');

            if (empty($this->models)) {
                $this->models = $vehicles->pluck('model')->filter()->unique()->values()->all();
            }
        } else {
            $vehicles = Mobil::whereIn('model', $this->models)->get()->keyBy('nomor_chassis');
        }
        $chassisList = $vehicles->keys()->toArray();

        // Query transactions with relations
        $query = Htransaksi::with(['customer', 'mobil', 'supplier', 'dtransaksi'])
            ->whereIn('nomor_chassis', $chassisList);

        if ($this->startDate && $this->endDate) {
            $query->whereBetween('tanggal_job', [$this->startDate, $this->endDate]);
        } elseif ($this->startDate) {
            $query->where('tanggal_job', '>=', $this->startDate);
        } elseif ($this->endDate) {
            $query->where('tanggal_job', '<=', $this->endDate);
        }

        $query->orderBy('tanggal_job', 'asc');
        $transactions = $query->get();

        // Initialize structured containers for each Model
        $modelGroups = [];
        foreach ($this->models as $m) {
            $registeredVehicles = $vehicles->filter(fn($v) => $v->model === $m);
            $modelGroups[$m] = [
                'model' => $m,
                'registered_count' => $registeredVehicles->count(),
                'active_vehicles' => [],
                'vehicle_details' => [],
                'vy_rows' => [],
                'v_lifetime' => [],
                'totals' => self::initialTotals()
            ];
        }

        $customerData = [];

        foreach ($transactions as $tx) {
            $chassis = $tx->nomor_chassis;
            $v = $vehicles[$chassis] ?? null;
            $nopol = $v ? ($v->nomor_polisi ?: $v->nopol) : '-';
            $cust = trim($tx->customer->nama_customer ?? ($tx->customer->kode_customer ?? 'UNKNOWN / NON-CUSTOMER'));
            $thnMobil = $v ? (trim($v->tahun_pembuatan) ?: '-') : '-';
            $modelMobil = $v ? (trim($v->model) ?: '-') : '-';

            if (!isset($modelGroups[$modelMobil])) {
                $modelGroups[$modelMobil] = [
                    'model' => $modelMobil,
                    'registered_count' => 0,
                    'active_vehicles' => [],
                    'vehicle_details' => [],
                    'vy_rows' => [],
                    'v_lifetime' => [],
                    'totals' => self::initialTotals()
                ];
            }

            $modelGroups[$modelMobil]['active_vehicles'][$chassis] = true;

            $jobDate = $tx->tanggal_job;
            $jobDateFormatted = $jobDate ? date('d-m-Y', strtotime($jobDate)) : '-';
            $jobYear = $jobDate ? substr($jobDate, 0, 4) : 'UNKNOWN';

            // Calculate vehicle age in year of job
            $usiaUnit = '-';
            if (is_numeric($thnMobil) && is_numeric($jobYear)) {
                $diff = (int)$jobYear - (int)$thnMobil;
                $usiaUnit = $diff >= 0 ? 'Th ke-' . ($diff + 1) : '-';
            }

            $ppnVal = (float)($tx->harga_pajak ?? 0);

            $ketH = strtolower($tx->keterangan ?? '');
            $isHeaderAsuransi = (
                strpos($ketH, 'asuransi') !== false ||
                strpos($ketH, 'aswata') !== false ||
                strpos($ketH, 'bintang tlo') !== false ||
                strpos($ketH, 'nilai or') !== false ||
                strpos($ketH, 'klaim insiden') !== false ||
                strpos($ketH, 'klaim asuransi') !== false
            );

            // Job total breakdown
            $jobTotals = self::initialTotals();

            // Initialize vehicle bucket inside model
            if (!isset($modelGroups[$modelMobil]['vehicle_details'][$chassis])) {
                $modelGroups[$modelMobil]['vehicle_details'][$chassis] = [
                    'nopol' => $nopol,
                    'chassis' => $chassis,
                    'customer' => $cust,
                    'thn_mobil' => $thnMobil,
                    'jobs_count' => 0,
                    'items' => [],
                    'total' => 0
                ];
            } else {
                if ($cust !== 'UNKNOWN / NON-CUSTOMER') {
                    $modelGroups[$modelMobil]['vehicle_details'][$chassis]['customer'] = $cust;
                }
            }
            $modelGroups[$modelMobil]['vehicle_details'][$chassis]['jobs_count']++;

            $details = $tx->dtransaksi;

            // 1. POPULATE DETAIL ROWS GROUPED UNDER VEHICLE (Clean 14-Column Format)
            if ($details->isEmpty()) {
                $val = (float)($tx->harga_total ?? 0);
                $cat = self::categorizeLine($tx->keterangan, '', $isHeaderAsuransi);

                if ($cat === 'sparepart') {
                    if ((float)$tx->harga_oli > 0 && (float)$tx->harga_part == 0) {
                        $cat = 'oli';
                    } elseif ((float)$tx->harga_lbr > 0 && (float)$tx->harga_part == 0) {
                        $cat = 'jasa';
                    }
                }

                $jobTotals[$cat] += $val;
                if (str_starts_with($cat, 'ac_')) $jobTotals['subtotal_ac'] += $val;
                if (str_starts_with($cat, 'kop_')) $jobTotals['subtotal_kopling'] += $val;
                if (str_starts_with($cat, 'rem_')) $jobTotals['subtotal_rem'] += $val;

                list($sysName, $partName) = self::getCategoryLabels($cat);

                $modelGroups[$modelMobil]['vehicle_details'][$chassis]['items'][] = [
                    'nopol' => $nopol,
                    'customer' => $cust,
                    'nomor_job' => (string)$tx->nomor_job,
                    'tanggal_job' => $jobDateFormatted,
                    'posisi_km' => $tx->posisi_km ?: '-',
                    'product' => '-',
                    'deskripsi' => $tx->keterangan ?: 'Perawatan / Pekerjaan Umum',
                    'cat' => $cat,
                    'val' => $val,
                    'kategori_sistem' => $sysName,
                    'komponen_part' => $partName,
                    'jumlah' => 1,
                    'harga' => $val,
                    'total' => $val,
                    'keterangan' => $tx->keterangan ?: ($tx->supplier->nama_supplier ?? '-')
                ];
                $modelGroups[$modelMobil]['vehicle_details'][$chassis]['total'] += $val;
            } else {
                foreach ($details as $d) {
                    $qty = (float)($d->jumlah ?: 1);
                    $price = (float)($d->harga ?: 0);
                    $val = (float)($d->value > 0 ? $d->value : ($qty * $price));

                    $cat = self::categorizeLine($d->deskripsi, $d->mnt_grp, $isHeaderAsuransi, $d->note);

                    $jobTotals[$cat] += $val;
                    if (str_starts_with($cat, 'ac_')) $jobTotals['subtotal_ac'] += $val;
                    if (str_starts_with($cat, 'kop_')) $jobTotals['subtotal_kopling'] += $val;
                    if (str_starts_with($cat, 'rem_')) $jobTotals['subtotal_rem'] += $val;

                    list($sysName, $partName) = self::getCategoryLabels($cat);

                    $modelGroups[$modelMobil]['vehicle_details'][$chassis]['items'][] = [
                        'nopol' => $nopol,
                        'customer' => $cust,
                        'nomor_job' => (string)$tx->nomor_job,
                        'tanggal_job' => $jobDateFormatted,
                        'posisi_km' => $tx->posisi_km ?: '-',
                        'product' => $d->product ?: '-',
                        'deskripsi' => $d->deskripsi ?: '-',
                        'cat' => $cat,
                        'val' => $val,
                        'kategori_sistem' => $sysName,
                        'komponen_part' => $partName,
                        'jumlah' => $qty,
                        'harga' => $price,
                        'total' => $val,
                        'keterangan' => $d->note ?: ($tx->keterangan ?: ($tx->supplier->nama_supplier ?? '-'))
                    ];
                    $modelGroups[$modelMobil]['vehicle_details'][$chassis]['total'] += $val;
                }
            }

            // Accumulate model totals
            $modelGroups[$modelMobil]['totals']['jobs']++;
            foreach ($jobTotals as $k => $vAmt) {
                if ($k !== 'jobs') {
                    $modelGroups[$modelMobil]['totals'][$k] += $vAmt;
                }
            }
            $modelGroups[$modelMobil]['totals']['ppn'] += $ppnVal;

            // 2. Model's Vehicle x Year Matrix Rows
            $vyKey = $chassis . '_' . $jobYear;
            if (!isset($modelGroups[$modelMobil]['vy_rows'][$vyKey])) {
                $modelGroups[$modelMobil]['vy_rows'][$vyKey] = array_merge([
                    'customer' => $cust,
                    'nopol' => $nopol,
                    'chassis' => $chassis,
                    'model' => $modelMobil,
                    'thn_mobil' => $thnMobil,
                    'thn_job' => $jobYear,
                    'usia_unit' => $usiaUnit,
                    'job_count' => 0,
                ], self::initialTotals());
            }
            $modelGroups[$modelMobil]['vy_rows'][$vyKey]['job_count']++;
            foreach ($jobTotals as $k => $vAmt) {
                if ($k !== 'jobs') {
                    $modelGroups[$modelMobil]['vy_rows'][$vyKey][$k] += $vAmt;
                }
            }
            $modelGroups[$modelMobil]['vy_rows'][$vyKey]['ppn'] += $ppnVal;

            // 3. Model's Vehicle Lifetime Rows
            $vKey = $chassis;
            if (!isset($modelGroups[$modelMobil]['v_lifetime'][$vKey])) {
                $modelGroups[$modelMobil]['v_lifetime'][$vKey] = array_merge([
                    'customer' => $cust,
                    'nopol' => $nopol,
                    'chassis' => $chassis,
                    'model' => $modelMobil,
                    'thn_mobil' => $thnMobil,
                    'first_job' => $jobDate,
                    'last_job' => $jobDate,
                    'job_count' => 0,
                ], self::initialTotals());
            } else {
                if ($cust !== 'UNKNOWN / NON-CUSTOMER') {
                    $modelGroups[$modelMobil]['v_lifetime'][$vKey]['customer'] = $cust;
                }
                if ($jobDate && (!$modelGroups[$modelMobil]['v_lifetime'][$vKey]['first_job'] || $jobDate < $modelGroups[$modelMobil]['v_lifetime'][$vKey]['first_job'])) {
                    $modelGroups[$modelMobil]['v_lifetime'][$vKey]['first_job'] = $jobDate;
                }
                if ($jobDate && (!$modelGroups[$modelMobil]['v_lifetime'][$vKey]['last_job'] || $jobDate > $modelGroups[$modelMobil]['v_lifetime'][$vKey]['last_job'])) {
                    $modelGroups[$modelMobil]['v_lifetime'][$vKey]['last_job'] = $jobDate;
                }
            }
            $modelGroups[$modelMobil]['v_lifetime'][$vKey]['job_count']++;
            foreach ($jobTotals as $k => $vAmt) {
                if ($k !== 'jobs') {
                    $modelGroups[$modelMobil]['v_lifetime'][$vKey][$k] += $vAmt;
                }
            }
            $modelGroups[$modelMobil]['v_lifetime'][$vKey]['ppn'] += $ppnVal;

            // 4. Customer Summary
            $cKey = $cust;
            if (!isset($customerData[$cKey])) {
                $customerData[$cKey] = array_merge([
                    'customer' => $cust,
                    'vehicles' => [],
                    'job_count' => 0,
                ], self::initialTotals());
            }
            $customerData[$cKey]['vehicles'][$chassis] = true;
            $customerData[$cKey]['job_count']++;
            foreach ($jobTotals as $k => $vAmt) {
                if ($k !== 'jobs') {
                    $customerData[$cKey][$k] += $vAmt;
                }
            }
            $customerData[$cKey]['ppn'] += $ppnVal;
        }

        // Sort data inside each model group
        foreach ($modelGroups as $m => &$grp) {
            uasort($grp['vehicle_details'], function($a, $b) {
                $c = strcmp($a['customer'], $b['customer']);
                if ($c !== 0) return $c;
                return strcmp($a['nopol'], $b['nopol']);
            });

            uasort($grp['vy_rows'], function($a, $b) {
                $c = strcmp($a['customer'], $b['customer']);
                if ($c !== 0) return $c;
                $n = strcmp($a['nopol'], $b['nopol']);
                if ($n !== 0) return $n;
                return strcmp($a['thn_job'], $b['thn_job']);
            });

            uasort($grp['v_lifetime'], function($a, $b) {
                $c = strcmp($a['customer'], $b['customer']);
                if ($c !== 0) return $c;
                return strcmp($a['nopol'], $b['nopol']);
            });
        }
        unset($grp);

        // Sort Customer Data descending by Grand Total
        uasort($customerData, function($a, $b) {
            $rutinA = $a['subtotal_ac'] + $a['subtotal_kopling'] + $a['subtotal_rem'] + $a['ban'] + $a['oli'] + $a['aki'] + $a['suspensi'] + $a['mesin'] + $a['jasa'] + $a['sparepart'];
            $grandA = $rutinA + $a['asuransi'] + $a['ppn'];
            $rutinB = $b['subtotal_ac'] + $b['subtotal_kopling'] + $b['subtotal_rem'] + $b['ban'] + $b['oli'] + $b['aki'] + $b['suspensi'] + $b['mesin'] + $b['jasa'] + $b['sparepart'];
            $grandB = $rutinB + $b['asuransi'] + $b['ppn'];
            return $grandB <=> $rutinA;
        });

        return [
            new BatchProductMatrixModelSummarySheet(collect(array_values($modelGroups))),
            new BatchProductMatrixDetailJobSheet($modelGroups),
            new BatchProductMatrixDetailVerticalSheet($modelGroups),
            new BatchProductMatrixGroupedVehicleYearSheet($modelGroups),
            new BatchProductMatrixGroupedVehicleLifetimeSheet($modelGroups),
            new BatchProductMatrixCustomerSummarySheet(collect(array_values($customerData))),
        ];
    }
}

/**
 * Sheet 1: Rekapitulasi Eksekutif Per Model Mobil (2-Tier Header)
 */
class BatchProductMatrixModelSummarySheet implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle, WithEvents
{
    protected $data;

    public function __construct($data)
    {
        $this->data = $data;
    }

    public function title(): string
    {
        return 'Rekapitulasi Per Model';
    }

    public function headings(): array
    {
        return [
            // Row 1: Super Headers
            [
                'No', 'Model / Produk Mobil', 'Unit Terdaftar', 'Unit Ada Service', 'Transaksi Job',
                'SISTEM AC & PENDINGIN', '', '', '', '', '', '', '', '',
                'SISTEM KOPLING & TRANSMISI', '', '', '', '', '',
                'SISTEM REM', '', '', '', '', '', '',
                'Ban Luar & Roda (Rp)', 'Oli & Pelumas (Rp)', 'Aki / Accu (Rp)',
                'Suspensi & Kaki-kaki (Rp)', 'Mesin & Pengapian (Rp)', 'Jasa / Service Berkala (Rp)', 'Sparepart Lainnya (Rp)',
                'Asuransi Mandiri / Insiden (Rp)', 'Subtotal Mnt Rutin (Excl. Asr) (Rp)', 'Total Biaya (Inc. Asr) (Rp)',
                'PPN (Rp)', 'Grand Total (Rp)', 'Porsi Asuransi (%)'
            ],
            // Row 2: Sub-Headers for Specific Parts
            [
                '', '', '', '', '',
                'Magnetic Clutch (Rp)', 'Evaporator (Rp)', 'Condensor (Rp)', 'Freon & Oli AC (Rp)', 'Expansion Valve (Rp)', 'Compressor (Rp)', 'Filter AC / Kabin (Rp)', 'Service AC & Blower (Rp)', 'Subtotal AC (Rp)',
                'Disc Clutch / Plat (Rp)', 'Cover Clutch / Dekrup (Rp)', 'Release Bearing / Deklaher (Rp)', 'Cable Clutch / Kabel (Rp)', 'Jasa Ganti / Overhaul (Rp)', 'Subtotal Kopling (Rp)',
                'Brake Pad / Kampas Rem (Rp)', 'Brake Shoe / Tromol Blkg (Rp)', 'Disc Brake / Rotor (Rp)', 'Tromol / Drum (Rp)', 'Bubut Disc / Rematch (Rp)', 'Service Rem (Rp)', 'Subtotal Rem (Rp)',
                '', '', '', '', '', '', '',
                '', '', '', '', '', ''
            ]
        ];
    }

    public function collection()
    {
        $rows = [];
        $no = 1;

        $totReg = 0; $totActive = 0; $totJobs = 0;
        $totAcMag = 0; $totAcEvap = 0; $totAcCond = 0; $totAcFreon = 0; $totAcExp = 0; $totAcComp = 0; $totAcFilt = 0; $totAcSvc = 0; $totSubAc = 0;
        $totKopDisc = 0; $totKopCov = 0; $totKopBrg = 0; $totKopCbl = 0; $totKopOvh = 0; $totSubKop = 0;
        $totRemPad = 0; $totRemShoe = 0; $totRemDisc = 0; $totRemTrm = 0; $totRemBbt = 0; $totRemSvc = 0; $totSubRem = 0;
        $totBan = 0; $totOli = 0; $totAki = 0; $totSusp = 0; $totMsn = 0; $totJasa = 0; $totPart = 0;
        $totAsr = 0; $totRutin = 0; $totBiaya = 0; $totPpn = 0; $totGrand = 0;

        foreach ($this->data as $m) {
            $regCount = $m['registered_count'] ?? 0;
            $activeCount = count($m['active_vehicles'] ?? []);
            $t = $m['totals'];

            $subAc = $t['subtotal_ac'];
            $subKop = $t['subtotal_kopling'];
            $subRem = $t['subtotal_rem'];
            $rutin = $subAc + $subKop + $subRem + $t['ban'] + $t['oli'] + $t['aki'] + $t['suspensi'] + $t['mesin'] + $t['jasa'] + $t['sparepart'];
            $totalBiaya = $rutin + $t['asuransi'];
            $grand = $totalBiaya + $t['ppn'];
            $asrPct = $grand > 0 ? round(($t['asuransi'] / $grand) * 100, 2) . '%' : '0%';

            $totReg += $regCount; $totActive += $activeCount; $totJobs += $t['jobs'];
            $totAcMag += $t['ac_mag_clutch']; $totAcEvap += $t['ac_evaporator']; $totAcCond += $t['ac_condensor'];
            $totAcFreon += $t['ac_freon']; $totAcExp += $t['ac_expansi']; $totAcComp += $t['ac_compressor'];
            $totAcFilt += $t['ac_filter']; $totAcSvc += $t['ac_service']; $totSubAc += $subAc;
            $totKopDisc += $t['kop_disc']; $totKopCov += $t['kop_cover']; $totKopBrg += $t['kop_bearing'];
            $totKopCbl += $t['kop_cable']; $totKopOvh += $t['kop_overhaul']; $totSubKop += $subKop;
            $totRemPad += $t['rem_pad']; $totRemShoe += $t['rem_shoe']; $totRemDisc += $t['rem_disc'];
            $totRemTrm += $t['rem_tromol']; $totRemBbt += $t['rem_bubut']; $totRemSvc += $t['rem_service']; $totSubRem += $subRem;
            $totBan += $t['ban']; $totOli += $t['oli']; $totAki += $t['aki']; $totSusp += $t['suspensi'];
            $totMsn += $t['mesin']; $totJasa += $t['jasa']; $totPart += $t['sparepart'];
            $totAsr += $t['asuransi']; $totRutin += $rutin; $totBiaya += $totalBiaya; $totPpn += $t['ppn']; $totGrand += $grand;

            $rows[] = [
                $no++,
                $m['model'],
                $regCount,
                $activeCount,
                $t['jobs'],
                // AC
                $t['ac_mag_clutch'], $t['ac_evaporator'], $t['ac_condensor'], $t['ac_freon'], $t['ac_expansi'], $t['ac_compressor'], $t['ac_filter'], $t['ac_service'], $subAc,
                // Kopling
                $t['kop_disc'], $t['kop_cover'], $t['kop_bearing'], $t['kop_cable'], $t['kop_overhaul'], $subKop,
                // Rem
                $t['rem_pad'], $t['rem_shoe'], $t['rem_disc'], $t['rem_tromol'], $t['rem_bubut'], $t['rem_service'], $subRem,
                // Other Routine
                $t['ban'], $t['oli'], $t['aki'], $t['suspensi'], $t['mesin'], $t['jasa'], $t['sparepart'],
                // Totals
                $t['asuransi'], $rutin, $totalBiaya, $t['ppn'], $grand, $asrPct
            ];
        }

        $overallPct = $totGrand > 0 ? round(($totAsr / $totGrand) * 100, 2) . '%' : '0%';

        $rows[] = [
            'TOTAL',
            count($this->data) . ' Model / Varian Mobil',
            $totReg,
            $totActive,
            $totJobs,
            // AC
            $totAcMag, $totAcEvap, $totAcCond, $totAcFreon, $totAcExp, $totAcComp, $totAcFilt, $totAcSvc, $totSubAc,
            // Kopling
            $totKopDisc, $totKopCov, $totKopBrg, $totKopCbl, $totKopOvh, $totSubKop,
            // Rem
            $totRemPad, $totRemShoe, $totRemDisc, $totRemTrm, $totRemBbt, $totRemSvc, $totSubRem,
            // Other Routine
            $totBan, $totOli, $totAki, $totSusp, $totMsn, $totJasa, $totPart,
            // Totals
            $totAsr, $totRutin, $totBiaya, $totPpn, $totGrand, $overallPct
        ];

        return collect($rows);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function(AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = count($this->data) + 3;

                // Freeze panes so identification stays locked when scrolling right
                $sheet->freezePane('F3');

                // Row Heights
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getRowDimension(2)->setRowHeight(38); // Ample height for 2-line wrapped sub-headers

                // Alignment & Text Wrapping
                $sheet->getStyle('A1:AN2')->applyFromArray([
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'wrapText' => true
                    ]
                ]);

                // Vertical Merges (Cols A to E, AB to AN)
                foreach (['A', 'B', 'C', 'D', 'E', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI', 'AJ', 'AK', 'AL', 'AM', 'AN'] as $col) {
                    $sheet->mergeCells("{$col}1:{$col}2");
                    $sheet->getStyle("{$col}1:{$col}2")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
                    ]);
                }

                // Horizontal Merges & Group Styles
                // 1. AC Group (F1:N1)
                $sheet->mergeCells('F1:N1');
                $sheet->getStyle('F1:N1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0284C7']],
                ]);
                $sheet->getStyle('F2:M2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0369A1']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0F2FE']],
                ]);
                $sheet->getStyle('N2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0C4A6E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BAE6FD']],
                ]);

                // 2. Kopling Group (O1:T1)
                $sheet->mergeCells('O1:T1');
                $sheet->getStyle('O1:T1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
                ]);
                $sheet->getStyle('O2:S2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '3730A3']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2FF']],
                ]);
                $sheet->getStyle('T2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '312E81']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C7D2FE']],
                ]);

                // 3. Rem Group (U1:AA1)
                $sheet->mergeCells('U1:AA1');
                $sheet->getStyle('U1:AA1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']],
                ]);
                $sheet->getStyle('U2:Z2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '92400E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
                ]);
                $sheet->getStyle('AA2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '78350F']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FDE68A']],
                ]);

                // Highlight Asuransi Header (AI1:AI2) Crimson Red
                $sheet->getStyle('AI1:AI2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BE123C']],
                ]);

                // Total Row Styling
                $sheet->getStyle("A{$lastRow}:AN{$lastRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                    'borders' => [
                        'top' => ['borderStyle' => Border::BORDER_THIN],
                        'bottom' => ['borderStyle' => Border::BORDER_DOUBLE],
                    ],
                ]);

                // Number formatting
                $sheet->getStyle("C3:E{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("F3:AM{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
            }
        ];
    }
}

/**
 * Sheet 2: Detail Transaksi Matrix (FULL HORIZONTAL MATRIX WITH COLLAPSIBLE COLUMN & ROW GROUPS)
 */
class BatchProductMatrixDetailJobSheet extends DefaultValueBinder implements FromCollection, WithHeadings, WithColumnWidths, WithTitle, WithEvents, WithCustomValueBinder
{
    protected $modelGroups;
    protected $modelBanners = [];
    protected $vehicleBanners = [];
    protected $grandTotalRow = 0;

    public function __construct(array $modelGroups)
    {
        $this->modelGroups = $modelGroups;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,   // No
            'B' => 15,  // Nomor Polisi
            'C' => 28,  // Customer
            'D' => 18,  // Nomor Job
            'E' => 13,  // Tanggal Job
            'F' => 12,  // Posisi KM
            'G' => 16,  // Product
            'H' => 40,  // Deskripsi Pekerjaan / Part
            'I' => 8,   // Jumlah
            'J' => 15,  // Harga Satuan (Rp)
            // AC (K to S)
            'K' => 15, 'L' => 15, 'M' => 15, 'N' => 15, 'O' => 15, 'P' => 15, 'Q' => 15, 'R' => 15, 'S' => 18,
            // Kopling (T to Y)
            'T' => 15, 'U' => 15, 'V' => 15, 'W' => 15, 'X' => 15, 'Y' => 18,
            // Rem (Z to AF)
            'Z' => 15, 'AA' => 15, 'AB' => 15, 'AC' => 15, 'AD' => 15, 'AE' => 15, 'AF' => 18,
            // Other Routine (AG to AM)
            'AG' => 16, 'AH' => 16, 'AI' => 16, 'AJ' => 16, 'AK' => 16, 'AL' => 16, 'AM' => 16,
            // Asuransi, Total, Keterangan (AN to AP)
            'AN' => 18, 'AO' => 20, 'AP' => 30
        ];
    }

    public function bindValue(Cell $cell, $value)
    {
        $col = $cell->getColumn();
        if (in_array($col, ['B', 'C', 'D', 'E', 'F', 'G', 'AP'])) {
            $cell->setValueExplicit((string)$value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Detail Matrix (AC-Kopling-Rem)';
    }

    public function headings(): array
    {
        return [
            // Row 1: Super Headers
            [
                'No', 'Nomor Polisi', 'Customer', 'Nomor Job', 'Tanggal Job', 'Posisi KM', 'Product', 'Deskripsi Pekerjaan / Part', 'Jumlah', 'Harga Satuan (Rp)',
                'SISTEM AC & PENDINGIN', '', '', '', '', '', '', '', '',
                'SISTEM KOPLING & TRANSMISI', '', '', '', '', '',
                'SISTEM REM', '', '', '', '', '', '',
                'Ban Luar & Roda (Rp)', 'Oli & Pelumas (Rp)', 'Aki / Accu (Rp)',
                'Suspensi & Kaki-kaki (Rp)', 'Mesin & Pengapian (Rp)', 'Jasa / Service Rutin (Rp)', 'Sparepart Lainnya (Rp)',
                'Asuransi Mandiri / Insiden (Rp)', 'Total Biaya Item (Rp)', 'Keterangan / Supplier'
            ],
            // Row 2: Sub-Headers
            [
                '', '', '', '', '', '', '', '', '', '',
                'Magnetic Clutch (Rp)', 'Evaporator (Rp)', 'Condensor (Rp)', 'Freon & Oli AC (Rp)', 'Expansion Valve (Rp)', 'Compressor (Rp)', 'Filter AC / Kabin (Rp)', 'Service AC & Blower (Rp)', 'Subtotal AC (Rp)',
                'Disc Clutch / Plat (Rp)', 'Cover Clutch / Dekrup (Rp)', 'Release Bearing / Deklaher (Rp)', 'Cable Clutch / Kabel (Rp)', 'Jasa Ganti / Overhaul (Rp)', 'Subtotal Kopling (Rp)',
                'Brake Pad / Kampas Rem (Rp)', 'Brake Shoe / Tromol Blkg (Rp)', 'Disc Brake / Rotor (Rp)', 'Tromol / Drum (Rp)', 'Bubut Disc / Rematch (Rp)', 'Service Rem (Rp)', 'Subtotal Rem (Rp)',
                '', '', '', '', '', '', '',
                '', '', ''
            ]
        ];
    }

    public function collection()
    {
        $rows = [];
        $currentRow = 3;

        $costKeys = [
            'ac_mag_clutch', 'ac_evaporator', 'ac_condensor', 'ac_freon', 'ac_expansi', 'ac_compressor', 'ac_filter', 'ac_service', 'subtotal_ac',
            'kop_disc', 'kop_cover', 'kop_bearing', 'kop_cable', 'kop_overhaul', 'subtotal_kopling',
            'rem_pad', 'rem_shoe', 'rem_disc', 'rem_tromol', 'rem_bubut', 'rem_service', 'subtotal_rem',
            'ban', 'oli', 'aki', 'suspensi', 'mesin', 'jasa', 'sparepart',
            'asuransi',
            'total_biaya'
        ];
        $keyIndexMap = array_flip($costKeys);

        $overallTotals = array_fill_keys($costKeys, 0);
        $overallItems = 0;
        $overallVehicles = 0;

        $modelIndex = 1;

        foreach ($this->modelGroups as $modelName => $grp) {
            $vDetails = $grp['vehicle_details'] ?? [];
            if (empty($vDetails)) {
                continue;
            }

            $vehicleCount = count($vDetails);
            $overallVehicles += $vehicleCount;
            $modelTotalJobs = $grp['totals']['jobs'] ?? 0;

            $modelDetailCount = 0;
            foreach ($vDetails as $vd) {
                $modelDetailCount += count($vd['items']);
            }
            $overallItems += $modelDetailCount;

            // 1. MODEL BANNER HEADER (Outline Level 0)
            $modelBannerRow = $currentRow;
            $modelBannerText = "📌 MODEL $modelIndex: {$modelName}  ({$vehicleCount} Unit Kendaraan | {$modelTotalJobs} Transaksi Job | {$modelDetailCount} Detail Item)";
            $bannerData = array_fill(0, 42, '');
            $bannerData[0] = $modelBannerText;
            $rows[] = $bannerData;
            $currentRow++;

            $modelStartRow = $currentRow;
            $mTotals = array_fill_keys($costKeys, 0);

            $vIndex = 1;

            // 2. ITERATE VEHICLES WITHIN THIS MODEL
            foreach ($vDetails as $chassis => $vd) {
                $nopol = $vd['nopol'];
                $cust = $vd['customer'];
                $thnMobil = $vd['thn_mobil'];
                $items = $vd['items'];
                $itemCount = count($items);
                $jobsCount = $vd['jobs_count'];

                // VEHICLE SUB-BANNER (Outline Level 1)
                $vBannerRow = $currentRow;
                $vBannerText = "🚗 [{$vIndex}/{$vehicleCount}] PLAT: {$nopol}  |  Customer: {$cust}  |  Chassis: {$chassis}  |  Thn: {$thnMobil}  ({$jobsCount} Jobs, {$itemCount} Items)";
                $vBannerData = array_fill(0, 42, '');
                $vBannerData[0] = $vBannerText;
                $rows[] = $vBannerData;
                $currentRow++;

                $vDataStart = $currentRow;
                $itemNo = 1;
                $vTotals = array_fill_keys($costKeys, 0);

                // VEHICLE ITEM ROWS (Outline Level 2)
                foreach ($items as $r) {
                    $cat = $r['cat'] ?? 'sparepart';
                    $val = (float)($r['val'] ?? $r['total'] ?? 0);
                    $qty = $r['jumlah'] ?? 1;
                    $price = $r['harga'] ?? $val;

                    $costCells = array_fill(0, 31, '');

                    if (isset($keyIndexMap[$cat])) {
                        $costCells[$keyIndexMap[$cat]] = $val;
                    } else {
                        $costCells[$keyIndexMap['sparepart']] = $val;
                    }

                    if (str_starts_with($cat, 'ac_')) {
                        $costCells[$keyIndexMap['subtotal_ac']] = $val;
                    } elseif (str_starts_with($cat, 'kop_')) {
                        $costCells[$keyIndexMap['subtotal_kopling']] = $val;
                    } elseif (str_starts_with($cat, 'rem_')) {
                        $costCells[$keyIndexMap['subtotal_rem']] = $val;
                    }
                    $costCells[$keyIndexMap['total_biaya']] = $val;

                    foreach ($costKeys as $idx => $k) {
                        if ($costCells[$idx] !== '') {
                            $vTotals[$k] += $costCells[$idx];
                        }
                    }

                    $rows[] = array_merge([
                        $itemNo++,
                        $r['nopol'],
                        $r['customer'],
                        (string)$r['nomor_job'],
                        $r['tanggal_job'],
                        $r['posisi_km'],
                        $r['product'],
                        $r['deskripsi'],
                        $qty,
                        $price
                    ], $costCells, [
                        $r['keterangan']
                    ]);
                    $currentRow++;
                }
                $vDataEnd = $currentRow - 1;

                // VEHICLE SUBTOTAL ROW (Outline Level 1)
                $vSubRow = $currentRow;
                $vSubRowData = array_fill(0, 10, '');
                $vSubRowData[0] = "SUBTOTAL PLAT: {$nopol} ({$itemCount} Items)";
                $vSubCosts = [];
                foreach ($costKeys as $k) {
                    $vSubCosts[] = $vTotals[$k];
                    $mTotals[$k] += $vTotals[$k];
                }
                $rows[] = array_merge($vSubRowData, $vSubCosts, ['']);
                $currentRow++;

                $this->vehicleBanners[] = [
                    'banner' => $vBannerRow,
                    'data_start' => $vDataStart,
                    'data_end' => $vDataEnd,
                    'subtotal' => $vSubRow
                ];

                $vIndex++;
            }

            // 3. MODEL SUBTOTAL ROW (Outline Level 0)
            $modelSubRow = $currentRow;
            $mSubRowData = array_fill(0, 10, '');
            $mSubRowData[0] = "SUBTOTAL MODEL $modelIndex: {$modelName} ({$vehicleCount} Kendaraan | {$modelDetailCount} Items)";
            $mSubCosts = [];
            foreach ($costKeys as $k) {
                $mSubCosts[] = $mTotals[$k];
                $overallTotals[$k] += $mTotals[$k];
            }
            $rows[] = array_merge($mSubRowData, $mSubCosts, ['']);
            $currentRow++;

            // SPACER ROW
            $rows[] = array_fill(0, 42, '');
            $currentRow++;

            $this->modelBanners[] = [
                'banner' => $modelBannerRow,
                'model_start' => $modelStartRow,
                'model_end' => $modelSubRow - 1,
                'subtotal' => $modelSubRow
            ];

            $modelIndex++;
        }

        // 4. GRAND TOTAL FOOTER (ALL MODELS & VEHICLES)
        $this->grandTotalRow = $currentRow;
        $gtRowData = array_fill(0, 10, '');
        $gtRowData[0] = "GRAND TOTAL KESELURUHAN ({$overallVehicles} KENDARAAN | {$overallItems} DETAIL ITEMS | " . count($this->modelBanners) . " MODEL)";
        $gtCosts = [];
        foreach ($costKeys as $k) {
            $gtCosts[] = $overallTotals[$k];
        }
        $rows[] = array_merge($gtRowData, $gtCosts, ['']);

        return collect($rows);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function(AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setShowSummaryBelow(true);
                $sheet->setShowSummaryRight(true);

                // Freeze panes at Column K so Identification (Cols A to J) stays pinned
                $sheet->freezePane('K3');

                // Row Heights
                $sheet->getRowDimension(1)->setRowHeight(28);
                $sheet->getRowDimension(2)->setRowHeight(38);

                // Alignment & Text Wrapping
                $sheet->getStyle('A1:AP2')->applyFromArray([
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'wrapText' => true
                    ]
                ]);

                // Vertical Merges (Cols A to J, AG to AP)
                foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'AG', 'AH', 'AI', 'AJ', 'AK', 'AL', 'AM', 'AN', 'AO', 'AP'] as $col) {
                    $sheet->mergeCells("{$col}1:{$col}2");
                    $sheet->getStyle("{$col}1:{$col}2")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                    ]);
                }

                // Horizontal Merges & Group Styles
                // 1. AC Group (K1:S1)
                $sheet->mergeCells('K1:S1');
                $sheet->getStyle('K1:S1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0284C7']],
                ]);
                $sheet->getStyle('K2:R2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0369A1']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0F2FE']],
                ]);
                $sheet->getStyle('S2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0C4A6E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BAE6FD']],
                ]);

                // 2. Kopling Group (T1:Y1)
                $sheet->mergeCells('T1:Y1');
                $sheet->getStyle('T1:Y1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
                ]);
                $sheet->getStyle('T2:X2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '3730A3']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2FF']],
                ]);
                $sheet->getStyle('Y2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '312E81']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C7D2FE']],
                ]);

                // 3. Rem Group (Z1:AF1)
                $sheet->mergeCells('Z1:AF1');
                $sheet->getStyle('Z1:AF1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']],
                ]);
                $sheet->getStyle('Z2:AE2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '92400E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
                ]);
                $sheet->getStyle('AF2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '78350F']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FDE68A']],
                ]);

                // Highlight Asuransi Header (AN1:AN2) Crimson Red
                $sheet->getStyle('AN1:AN2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BE123C']],
                ]);

                // Highlight Total Biaya Header (AO1:AO2) Dark Slate
                $sheet->getStyle('AO1:AO2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                ]);

                // Column Outlining for Collapsible Part Groups
                foreach (['K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R'] as $c) {
                    $sheet->getColumnDimension($c)->setOutlineLevel(1)->setVisible(true);
                }
                foreach (['T', 'U', 'V', 'W', 'X'] as $c) {
                    $sheet->getColumnDimension($c)->setOutlineLevel(1)->setVisible(true);
                }
                foreach (['Z', 'AA', 'AB', 'AC', 'AD', 'AE'] as $c) {
                    $sheet->getColumnDimension($c)->setOutlineLevel(1)->setVisible(true);
                }

                // Style Model Banners & Subtotals
                foreach ($this->modelBanners as $mb) {
                    $b = $mb['banner'];
                    $sub = $mb['subtotal'];

                    // Merge only across columns A to J so banner text stays visible when scrolling
                    $sheet->mergeCells("A{$b}:J{$b}");
                    $sheet->getStyle("A{$b}:AP{$b}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT]
                    ]);
                    $sheet->getRowDimension($b)->setRowHeight(26);

                    // Model Subtotal
                    $sheet->mergeCells("A{$sub}:J{$sub}");
                    $sheet->getStyle("A{$sub}:AP{$sub}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '1E293B'], 'size' => 10],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C7D2FE']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '6366F1']],
                            'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '312E81']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($sub)->setRowHeight(24);
                }

                // Style Vehicle Sub-Banners & Subtotals
                foreach ($this->vehicleBanners as $vb) {
                    $vbRow = $vb['banner'];
                    $vSubRow = $vb['subtotal'];

                    // Merge only across columns A to J
                    $sheet->mergeCells("A{$vbRow}:J{$vbRow}");
                    $sheet->getStyle("A{$vbRow}:AP{$vbRow}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '1E293B'], 'size' => 10],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0E7FF']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT]
                    ]);
                    $sheet->getRowDimension($vbRow)->setRowHeight(22);
                    $sheet->getRowDimension($vbRow)->setOutlineLevel(1)->setVisible(true);

                    // Detail items rows (Outline Level 2)
                    for ($r = $vb['data_start']; $r <= $vb['data_end']; $r++) {
                        $sheet->getRowDimension($r)->setOutlineLevel(2)->setVisible(true);
                    }

                    // Vehicle Subtotal
                    $sheet->mergeCells("A{$vSubRow}:J{$vSubRow}");
                    $sheet->getStyle("A{$vSubRow}:AP{$vSubRow}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '334155'], 'size' => 9],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                            'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($vSubRow)->setRowHeight(20);
                    $sheet->getRowDimension($vSubRow)->setOutlineLevel(1)->setVisible(true);
                }

                // Grand Total Row
                $gt = $this->grandTotalRow;
                if ($gt > 0) {
                    $sheet->mergeCells("A{$gt}:J{$gt}");
                    $sheet->getStyle("A{$gt}:AP{$gt}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '475569']],
                            'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => 'FFFFFF']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($gt)->setRowHeight(26);
                }

                // Text format on Column D (Nomor Job) & Identification
                $sheet->getStyle('D3:D' . ($gt > 0 ? $gt : 200))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                $sheet->getStyle('B3:C' . ($gt > 0 ? $gt : 200))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

                // Number format on Currency Columns K to AO
                $sheet->getStyle('J3:AO' . ($gt > 0 ? $gt : 200))->getNumberFormat()->setFormatCode('#,##0;(#,##0);"-"');
            }
        ];
    }
}

/**
 * Sheet 3: Detail Transaksi Log Vertikal (CLEAN 14-COLUMN FORMAT FOR QUICK FILTERING)
 */
class BatchProductMatrixDetailVerticalSheet extends DefaultValueBinder implements FromCollection, WithHeadings, WithColumnWidths, WithTitle, WithEvents, WithCustomValueBinder
{
    protected $modelGroups;
    protected $modelBanners = [];
    protected $vehicleBanners = [];
    protected $grandTotalRow = 0;

    public function __construct(array $modelGroups)
    {
        $this->modelGroups = $modelGroups;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 7,   // No
            'B' => 16,  // Nomor Polisi
            'C' => 32,  // Customer
            'D' => 20,  // Nomor Job
            'E' => 14,  // Tanggal Job
            'F' => 13,  // Posisi KM
            'G' => 18,  // Product
            'H' => 45,  // Deskripsi Pekerjaan / Part
            'I' => 26,  // Kategori Sistem
            'J' => 28,  // Komponen / Part
            'K' => 9,   // Jumlah
            'L' => 16,  // Harga Satuan (Rp)
            'M' => 18,  // Total Biaya Item (Rp)
            'N' => 35,  // Keterangan / Supplier
        ];
    }

    public function bindValue(Cell $cell, $value)
    {
        $col = $cell->getColumn();
        if (in_array($col, ['B', 'C', 'D', 'E', 'F', 'G', 'I', 'J', 'N'])) {
            $cell->setValueExplicit((string)$value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Detail Log (Vertikal)';
    }

    public function headings(): array
    {
        return [
            'No',
            'Nomor Polisi',
            'Customer',
            'Nomor Job',
            'Tanggal Job',
            'Posisi KM',
            'Product',
            'Deskripsi Pekerjaan / Part',
            'Kategori Sistem',
            'Komponen / Part',
            'Jumlah',
            'Harga Satuan (Rp)',
            'Total Biaya Item (Rp)',
            'Keterangan / Supplier'
        ];
    }

    public function collection()
    {
        $rows = [];
        $currentRow = 2;

        $overallTotal = 0;
        $overallItems = 0;
        $overallVehicles = 0;

        $modelIndex = 1;

        foreach ($this->modelGroups as $modelName => $grp) {
            $vDetails = $grp['vehicle_details'] ?? [];
            if (empty($vDetails)) {
                continue;
            }

            $vehicleCount = count($vDetails);
            $overallVehicles += $vehicleCount;
            $modelTotalJobs = $grp['totals']['jobs'] ?? 0;

            $modelDetailCount = 0;
            foreach ($vDetails as $vd) {
                $modelDetailCount += count($vd['items']);
            }
            $overallItems += $modelDetailCount;

            // 1. MODEL BANNER HEADER (Outline Level 0)
            $modelBannerRow = $currentRow;
            $modelBannerText = "📌 MODEL $modelIndex: {$modelName}  ({$vehicleCount} Unit Kendaraan | {$modelTotalJobs} Transaksi Job | {$modelDetailCount} Detail Item)";
            $bannerData = array_fill(0, 14, '');
            $bannerData[0] = $modelBannerText;
            $rows[] = $bannerData;
            $currentRow++;

            $modelStartRow = $currentRow;
            $modelSubTotal = 0;

            $vIndex = 1;

            // 2. ITERATE VEHICLES WITHIN THIS MODEL
            foreach ($vDetails as $chassis => $vd) {
                $nopol = $vd['nopol'];
                $cust = $vd['customer'];
                $thnMobil = $vd['thn_mobil'];
                $items = $vd['items'];
                $itemCount = count($items);
                $jobsCount = $vd['jobs_count'];
                $vTot = $vd['total'];

                // VEHICLE SUB-BANNER (Outline Level 1)
                $vBannerRow = $currentRow;
                $vBannerText = "🚗 [{$vIndex}/{$vehicleCount}] PLAT: {$nopol}  |  Customer: {$cust}  |  Chassis: {$chassis}  |  Thn: {$thnMobil}  ({$jobsCount} Jobs, {$itemCount} Items)";
                $vBannerData = array_fill(0, 14, '');
                $vBannerData[0] = $vBannerText;
                $rows[] = $vBannerData;
                $currentRow++;

                $vDataStart = $currentRow;
                $itemNo = 1;

                // VEHICLE ITEM ROWS (Outline Level 2)
                foreach ($items as $r) {
                    $rows[] = [
                        $itemNo++,
                        $r['nopol'],
                        $r['customer'],
                        (string)$r['nomor_job'],
                        $r['tanggal_job'],
                        $r['posisi_km'],
                        $r['product'],
                        $r['deskripsi'],
                        $r['kategori_sistem'],
                        $r['komponen_part'],
                        $r['jumlah'],
                        $r['harga'],
                        $r['total'],
                        $r['keterangan']
                    ];
                    $currentRow++;
                }
                $vDataEnd = $currentRow - 1;

                // VEHICLE SUBTOTAL ROW (Outline Level 1)
                $vSubRow = $currentRow;
                $rows[] = [
                    "SUBTOTAL PLAT: {$nopol} ({$itemCount} Items)",
                    '', '', '', '', '', '', '', '', '', '', '',
                    $vTot,
                    ''
                ];
                $currentRow++;

                $this->vehicleBanners[] = [
                    'banner' => $vBannerRow,
                    'data_start' => $vDataStart,
                    'data_end' => $vDataEnd,
                    'subtotal' => $vSubRow
                ];

                $modelSubTotal += $vTot;
                $vIndex++;
            }

            // 3. MODEL SUBTOTAL ROW (Outline Level 0)
            $modelSubRow = $currentRow;
            $rows[] = [
                "SUBTOTAL MODEL $modelIndex: {$modelName} ({$vehicleCount} Kendaraan | {$modelDetailCount} Items)",
                '', '', '', '', '', '', '', '', '', '', '',
                $modelSubTotal,
                ''
            ];
            $currentRow++;

            // SPACER ROW
            $rows[] = array_fill(0, 14, '');
            $currentRow++;

            $this->modelBanners[] = [
                'banner' => $modelBannerRow,
                'model_start' => $modelStartRow,
                'model_end' => $modelSubRow - 1,
                'subtotal' => $modelSubRow
            ];

            $overallTotal += $modelSubTotal;
            $modelIndex++;
        }

        // 4. GRAND TOTAL FOOTER (ALL MODELS & VEHICLES)
        $this->grandTotalRow = $currentRow;
        $rows[] = [
            'GRAND TOTAL KESELURUHAN (' . $overallVehicles . ' KENDARAAN | ' . $overallItems . ' ITEMS | ' . count($this->modelBanners) . ' MODEL)',
            '', '', '', '', '', '', '', '', '', '', '',
            $overallTotal,
            ''
        ];

        return collect($rows);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function(AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setShowSummaryBelow(true);

                // Freeze panes so Nopol and Customer stay visible when scrolling
                $sheet->freezePane('E2');

                // Master Header Row 1
                $sheet->getStyle('A1:N1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_CENTER]
                ]);
                $sheet->getRowDimension(1)->setRowHeight(28);

                // Color-code Category Columns
                $sheet->getStyle('I1')->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0284C7']], // Sky Blue
                ]);
                $sheet->getStyle('J1')->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']], // Indigo
                ]);

                // Style Model Banners & Subtotals
                foreach ($this->modelBanners as $mb) {
                    $b = $mb['banner'];
                    $sub = $mb['subtotal'];

                    // Model Banner Header
                    $sheet->mergeCells("A{$b}:N{$b}");
                    $sheet->getStyle("A{$b}:N{$b}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT]
                    ]);
                    $sheet->getRowDimension($b)->setRowHeight(26);

                    // Model Subtotal
                    $sheet->mergeCells("A{$sub}:L{$sub}");
                    $sheet->getStyle("A{$sub}:N{$sub}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '1E293B'], 'size' => 10],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C7D2FE']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '6366F1']],
                            'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '312E81']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($sub)->setRowHeight(24);
                }

                // Style Vehicle Sub-Banners & Subtotals
                foreach ($this->vehicleBanners as $vb) {
                    $vbRow = $vb['banner'];
                    $vSubRow = $vb['subtotal'];

                    // Vehicle Banner
                    $sheet->mergeCells("A{$vbRow}:N{$vbRow}");
                    $sheet->getStyle("A{$vbRow}:N{$vbRow}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '1E293B'], 'size' => 10],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0E7FF']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT]
                    ]);
                    $sheet->getRowDimension($vbRow)->setRowHeight(22);
                    $sheet->getRowDimension($vbRow)->setOutlineLevel(1)->setVisible(true);

                    // Detail items rows (Outline Level 2)
                    for ($r = $vb['data_start']; $r <= $vb['data_end']; $r++) {
                        $sheet->getRowDimension($r)->setOutlineLevel(2)->setVisible(true);
                    }

                    // Vehicle Subtotal
                    $sheet->mergeCells("A{$vSubRow}:L{$vSubRow}");
                    $sheet->getStyle("A{$vSubRow}:N{$vSubRow}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '334155'], 'size' => 9],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                            'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($vSubRow)->setRowHeight(20);
                    $sheet->getRowDimension($vSubRow)->setOutlineLevel(1)->setVisible(true);
                }

                // Grand Total Row
                $gt = $this->grandTotalRow;
                if ($gt > 0) {
                    $sheet->mergeCells("A{$gt}:L{$gt}");
                    $sheet->getStyle("A{$gt}:N{$gt}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '475569']],
                            'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => 'FFFFFF']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($gt)->setRowHeight(26);
                }

                // Text format on Column D (Nomor Job) & Identification
                $sheet->getStyle('D2:D' . ($gt > 0 ? $gt : 200))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                $sheet->getStyle('B2:C' . ($gt > 0 ? $gt : 200))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

                // Currency format on columns L & M
                $sheet->getStyle('L2:M' . ($gt > 0 ? $gt : 200))->getNumberFormat()->setFormatCode('#,##0');
            }
        ];
    }
}

/**
 * Sheet 3: Matrix Per Kendaraan & Tahun Transaksi (2-Tier Header with Freeze Panes)
 */
class BatchProductMatrixGroupedVehicleYearSheet extends DefaultValueBinder implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle, WithEvents, WithCustomValueBinder
{
    protected $modelGroups;
    protected $sectionRanges = [];
    protected $grandTotalRow = 0;

    public function __construct(array $modelGroups)
    {
        $this->modelGroups = $modelGroups;
    }

    public function bindValue(Cell $cell, $value)
    {
        $col = $cell->getColumn();
        if (in_array($col, ['B', 'C', 'D', 'E', 'F', 'G', 'H'])) {
            $cell->setValueExplicit((string)$value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Matrix Per Nopol & Tahun';
    }

    public function headings(): array
    {
        return [
            // Row 1: Super Headers
            [
                'No', 'Customer', 'Nomor Polisi', 'Nomor Chassis', 'Model Kendaraan', 'Tahun Kendaraan', 'Tahun Transaksi', 'Usia Unit', 'Jumlah Job',
                'SISTEM AC & PENDINGIN', '', '', '', '', '', '', '', '',
                'SISTEM KOPLING & TRANSMISI', '', '', '', '', '',
                'SISTEM REM', '', '', '', '', '', '',
                'Ban Luar & Roda (Rp)', 'Oli & Pelumas (Rp)', 'Aki / Accu (Rp)',
                'Suspensi & Kaki-kaki (Rp)', 'Mesin & Pengapian (Rp)', 'Jasa / Service Rutin (Rp)', 'Sparepart Lainnya (Rp)',
                'Asuransi Mandiri / Insiden (Rp)', 'Subtotal Mnt Rutin (Excl. Asr) (Rp)', 'Total Biaya (Inc. Asr) (Rp)',
                'PPN (Rp)', 'Grand Total (Rp)'
            ],
            // Row 2: Sub-Headers
            [
                '', '', '', '', '', '', '', '', '',
                'Magnetic Clutch (Rp)', 'Evaporator (Rp)', 'Condensor (Rp)', 'Freon & Oli AC (Rp)', 'Expansion Valve (Rp)', 'Compressor (Rp)', 'Filter AC / Kabin (Rp)', 'Service AC & Blower (Rp)', 'Subtotal AC (Rp)',
                'Disc Clutch / Plat (Rp)', 'Cover Clutch / Dekrup (Rp)', 'Release Bearing / Deklaher (Rp)', 'Cable Clutch / Kabel (Rp)', 'Jasa Ganti / Overhaul (Rp)', 'Subtotal Kopling (Rp)',
                'Brake Pad / Kampas Rem (Rp)', 'Brake Shoe / Tromol Blkg (Rp)', 'Disc Brake / Rotor (Rp)', 'Tromol / Drum (Rp)', 'Bubut Disc / Rematch (Rp)', 'Service Rem (Rp)', 'Subtotal Rem (Rp)',
                '', '', '', '', '', '', '',
                '', '', '', '', ''
            ]
        ];
    }

    public function collection()
    {
        $rows = [];
        $currentRow = 3;

        $overallJobs = 0;
        $overallTotals = BatchProductModelCostMatrixExport::initialTotals();
        $overallRutin = 0; $overallBiaya = 0; $overallPpn = 0; $overallGrand = 0;

        $modelIndex = 1;

        foreach ($this->modelGroups as $modelName => $grp) {
            $vyRows = $grp['vy_rows'] ?? [];
            if (empty($vyRows)) {
                continue;
            }

            $unitCount = count($grp['active_vehicles'] ?? []);
            $jobCount = $grp['totals']['jobs'] ?? 0;
            $dataRowCount = count($vyRows);

            // 1. BANNER
            $bannerRowNumber = $currentRow;
            $bannerText = "📌 MODEL $modelIndex: {$modelName}  ({$unitCount} Unit Kendaraan | {$jobCount} Transaksi Job | {$dataRowCount} Baris Nopol-Tahun)";
            $bannerData = array_fill(0, 43, '');
            $bannerData[0] = $bannerText;
            $rows[] = $bannerData;
            $currentRow++;

            // 2. DATA ROWS
            $startDataRow = $currentRow;
            $itemNo = 1;

            $subJobs = 0;
            $subTotals = BatchProductModelCostMatrixExport::initialTotals();
            $subRutin = 0; $subBiaya = 0; $subPpn = 0; $subGrand = 0;

            foreach ($vyRows as $r) {
                $subAc = $r['subtotal_ac'];
                $subKop = $r['subtotal_kopling'];
                $subRem = $r['subtotal_rem'];
                $rutin = $subAc + $subKop + $subRem + $r['ban'] + $r['oli'] + $r['aki'] + $r['suspensi'] + $r['mesin'] + $r['jasa'] + $r['sparepart'];
                $totalBiaya = $rutin + $r['asuransi'];
                $grand = $totalBiaya + $r['ppn'];

                $subJobs += $r['job_count'];
                $subRutin += $rutin;
                $subBiaya += $totalBiaya;
                $subPpn += $r['ppn'];
                $subGrand += $grand;

                foreach ($subTotals as $k => $oldVal) {
                    if ($k !== 'jobs') {
                        $subTotals[$k] += ($r[$k] ?? 0);
                    }
                }

                $rows[] = [
                    $itemNo++,
                    $r['customer'],
                    $r['nopol'],
                    $r['chassis'],
                    $r['model'],
                    (string)$r['thn_mobil'],
                    (string)$r['thn_job'],
                    $r['usia_unit'],
                    $r['job_count'],
                    // AC
                    $r['ac_mag_clutch'], $r['ac_evaporator'], $r['ac_condensor'], $r['ac_freon'], $r['ac_expansi'], $r['ac_compressor'], $r['ac_filter'], $r['ac_service'], $subAc,
                    // Kopling
                    $r['kop_disc'], $r['kop_cover'], $r['kop_bearing'], $r['kop_cable'], $r['kop_overhaul'], $subKop,
                    // Rem
                    $r['rem_pad'], $r['rem_shoe'], $r['rem_disc'], $r['rem_tromol'], $r['rem_bubut'], $r['rem_service'], $subRem,
                    // Other Routine
                    $r['ban'], $r['oli'], $r['aki'], $r['suspensi'], $r['mesin'], $r['jasa'], $r['sparepart'],
                    // Totals
                    $r['asuransi'], $rutin, $totalBiaya, $r['ppn'], $grand
                ];
                $currentRow++;
            }
            $endDataRow = $currentRow - 1;

            // 3. SUBTOTAL ROW
            $subtotalRowNumber = $currentRow;
            $rows[] = [
                "SUBTOTAL MODEL $modelIndex: {$modelName}", '', '', '', '', '', '', '',
                $subJobs,
                // AC
                $subTotals['ac_mag_clutch'], $subTotals['ac_evaporator'], $subTotals['ac_condensor'], $subTotals['ac_freon'], $subTotals['ac_expansi'], $subTotals['ac_compressor'], $subTotals['ac_filter'], $subTotals['ac_service'], $subTotals['subtotal_ac'],
                // Kopling
                $subTotals['kop_disc'], $subTotals['kop_cover'], $subTotals['kop_bearing'], $subTotals['kop_cable'], $subTotals['kop_overhaul'], $subTotals['subtotal_kopling'],
                // Rem
                $subTotals['rem_pad'], $subTotals['rem_shoe'], $subTotals['rem_disc'], $subTotals['rem_tromol'], $subTotals['rem_bubut'], $subTotals['rem_service'], $subTotals['subtotal_rem'],
                // Other Routine
                $subTotals['ban'], $subTotals['oli'], $subTotals['aki'], $subTotals['suspensi'], $subTotals['mesin'], $subTotals['jasa'], $subTotals['sparepart'],
                // Totals
                $subTotals['asuransi'], $subRutin, $subBiaya, $subPpn, $subGrand
            ];
            $currentRow++;

            // 4. SPACER ROW
            $rows[] = array_fill(0, 43, '');
            $currentRow++;

            $this->sectionRanges[] = [
                'banner' => $bannerRowNumber,
                'data_start' => $startDataRow,
                'data_end' => $endDataRow,
                'subtotal' => $subtotalRowNumber
            ];

            $overallJobs += $subJobs;
            $overallRutin += $subRutin;
            $overallBiaya += $subBiaya;
            $overallPpn += $subPpn;
            $overallGrand += $subGrand;
            foreach ($overallTotals as $k => $oldVal) {
                if ($k !== 'jobs') {
                    $overallTotals[$k] += $subTotals[$k];
                }
            }

            $modelIndex++;
        }

        // 5. GRAND TOTAL
        $this->grandTotalRow = $currentRow;
        $rows[] = [
            'GRAND TOTAL KESELURUHAN (' . count($this->sectionRanges) . ' MODEL TERPILIH)',
            '', '', '', '', '', '', '',
            $overallJobs,
            // AC
            $overallTotals['ac_mag_clutch'], $overallTotals['ac_evaporator'], $overallTotals['ac_condensor'], $overallTotals['ac_freon'], $overallTotals['ac_expansi'], $overallTotals['ac_compressor'], $overallTotals['ac_filter'], $overallTotals['ac_service'], $overallTotals['subtotal_ac'],
            // Kopling
            $overallTotals['kop_disc'], $overallTotals['kop_cover'], $overallTotals['kop_bearing'], $overallTotals['kop_cable'], $overallTotals['kop_overhaul'], $overallTotals['subtotal_kopling'],
            // Rem
            $overallTotals['rem_pad'], $overallTotals['rem_shoe'], $overallTotals['rem_disc'], $overallTotals['rem_tromol'], $overallTotals['rem_bubut'], $overallTotals['rem_service'], $overallTotals['subtotal_rem'],
            // Other Routine
            $overallTotals['ban'], $overallTotals['oli'], $overallTotals['aki'], $overallTotals['suspensi'], $overallTotals['mesin'], $overallTotals['jasa'], $overallTotals['sparepart'],
            // Totals
            $overallTotals['asuransi'], $overallRutin, $overallBiaya, $overallPpn, $overallGrand
        ];

        return collect($rows);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function(AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setShowSummaryBelow(true);

                // Freeze panes at Column J so Identification stays pinned
                $sheet->freezePane('J3');

                // Row Heights
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getRowDimension(2)->setRowHeight(38);

                // Alignment & Text Wrapping
                $sheet->getStyle('A1:AQ2')->applyFromArray([
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'wrapText' => true
                    ]
                ]);

                // Vertical Merges (Cols A to I, AF to AQ)
                foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'AF', 'AG', 'AH', 'AI', 'AJ', 'AK', 'AL', 'AM', 'AN', 'AO', 'AP', 'AQ'] as $col) {
                    $sheet->mergeCells("{$col}1:{$col}2");
                    $sheet->getStyle("{$col}1:{$col}2")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                    ]);
                }

                // Horizontal Merges for Groups
                // 1. AC Group (J1:R1)
                $sheet->mergeCells('J1:R1');
                $sheet->getStyle('J1:R1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0284C7']],
                ]);
                $sheet->getStyle('J2:Q2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0369A1']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0F2FE']],
                ]);
                $sheet->getStyle('R2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0C4A6E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BAE6FD']],
                ]);

                // 2. Kopling Group (S1:X1)
                $sheet->mergeCells('S1:X1');
                $sheet->getStyle('S1:X1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
                ]);
                $sheet->getStyle('S2:W2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '3730A3']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2FF']],
                ]);
                $sheet->getStyle('X2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '312E81']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C7D2FE']],
                ]);

                // 3. Rem Group (Y1:AE1)
                $sheet->mergeCells('Y1:AE1');
                $sheet->getStyle('Y1:AE1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']],
                ]);
                $sheet->getStyle('Y2:AD2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '92400E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
                ]);
                $sheet->getStyle('AE2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '78350F']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FDE68A']],
                ]);

                // Highlight Asuransi Header (AM1:AM2) Crimson Red
                $sheet->getStyle('AM1:AM2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BE123C']],
                ]);

                // Section Styling - Merge only over identification columns A to I so text doesn't disappear
                foreach ($this->sectionRanges as $sec) {
                    $b = $sec['banner'];
                    $sub = $sec['subtotal'];

                    $sheet->mergeCells("A{$b}:I{$b}");
                    $sheet->getStyle("A{$b}:AQ{$b}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '312E81']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT]
                    ]);
                    $sheet->getRowDimension($b)->setRowHeight(26);

                    for ($r = $sec['data_start']; $r <= $sec['data_end']; $r++) {
                        $sheet->getRowDimension($r)->setOutlineLevel(1)->setVisible(true);
                    }

                    $sheet->mergeCells("A{$sub}:H{$sub}");
                    $sheet->getStyle("A{$sub}:AQ{$sub}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '1E293B']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2FF']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                            'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '6366F1']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($sub)->setRowHeight(22);
                }

                $gt = $this->grandTotalRow;
                if ($gt > 0) {
                    $sheet->mergeCells("A{$gt}:H{$gt}");
                    $sheet->getStyle("A{$gt}:AQ{$gt}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '475569']],
                            'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => 'FFFFFF']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($gt)->setRowHeight(26);
                }

                $sheet->getStyle('I3:AQ' . ($gt > 0 ? $gt : 100))->getNumberFormat()->setFormatCode('#,##0');
            }
        ];
    }
}

/**
 * Sheet 4: Total Kumulatif Per Mobil (2-Tier Header with Freeze Panes)
 */
class BatchProductMatrixGroupedVehicleLifetimeSheet extends DefaultValueBinder implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle, WithEvents, WithCustomValueBinder
{
    protected $modelGroups;
    protected $sectionRanges = [];
    protected $grandTotalRow = 0;

    public function __construct(array $modelGroups)
    {
        $this->modelGroups = $modelGroups;
    }

    public function bindValue(Cell $cell, $value)
    {
        $col = $cell->getColumn();
        if (in_array($col, ['B', 'C', 'D', 'E', 'F', 'G', 'H'])) {
            $cell->setValueExplicit((string)$value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Kumulatif Per Mobil';
    }

    public function headings(): array
    {
        return [
            // Row 1: Super Headers
            [
                'No', 'Customer Terakhir', 'Nomor Polisi', 'Nomor Chassis', 'Model Kendaraan', 'Tahun Kendaraan', 'Job Pertama', 'Job Terakhir', 'Total Job',
                'SISTEM AC & PENDINGIN', '', '', '', '', '', '', '', '',
                'SISTEM KOPLING & TRANSMISI', '', '', '', '', '',
                'SISTEM REM', '', '', '', '', '', '',
                'Ban Luar & Roda (Rp)', 'Oli & Pelumas (Rp)', 'Aki / Accu (Rp)',
                'Suspensi & Kaki-kaki (Rp)', 'Mesin & Pengapian (Rp)', 'Jasa / Service Rutin (Rp)', 'Sparepart Lainnya (Rp)',
                'Asuransi Mandiri / Insiden (Rp)', 'Subtotal Mnt Rutin (Excl. Asr) (Rp)', 'Total Biaya (Inc. Asr) (Rp)',
                'PPN (Rp)', 'Grand Total (Rp)'
            ],
            // Row 2: Sub-Headers
            [
                '', '', '', '', '', '', '', '', '',
                'Magnetic Clutch (Rp)', 'Evaporator (Rp)', 'Condensor (Rp)', 'Freon & Oli AC (Rp)', 'Expansion Valve (Rp)', 'Compressor (Rp)', 'Filter AC / Kabin (Rp)', 'Service AC & Blower (Rp)', 'Subtotal AC (Rp)',
                'Disc Clutch / Plat (Rp)', 'Cover Clutch / Dekrup (Rp)', 'Release Bearing / Deklaher (Rp)', 'Cable Clutch / Kabel (Rp)', 'Jasa Ganti / Overhaul (Rp)', 'Subtotal Kopling (Rp)',
                'Brake Pad / Kampas Rem (Rp)', 'Brake Shoe / Tromol Blkg (Rp)', 'Disc Brake / Rotor (Rp)', 'Tromol / Drum (Rp)', 'Bubut Disc / Rematch (Rp)', 'Service Rem (Rp)', 'Subtotal Rem (Rp)',
                '', '', '', '', '', '', '',
                '', '', '', '', ''
            ]
        ];
    }

    public function collection()
    {
        $rows = [];
        $currentRow = 3;

        $overallJobs = 0;
        $overallTotals = BatchProductModelCostMatrixExport::initialTotals();
        $overallRutin = 0; $overallBiaya = 0; $overallPpn = 0; $overallGrand = 0;
        $overallUnits = 0;

        $modelIndex = 1;

        foreach ($this->modelGroups as $modelName => $grp) {
            $vRows = $grp['v_lifetime'] ?? [];
            if (empty($vRows)) {
                continue;
            }

            $unitCount = count($vRows);
            $overallUnits += $unitCount;

            // 1. SECTION BANNER
            $bannerRowNumber = $currentRow;
            $bannerText = "📌 MODEL $modelIndex: {$modelName} ({$unitCount} Unit Armada)";
            $bannerData = array_fill(0, 43, '');
            $bannerData[0] = $bannerText;
            $rows[] = $bannerData;
            $currentRow++;

            // 2. VEHICLE ROWS
            $startDataRow = $currentRow;
            $itemNo = 1;

            $subJobs = 0;
            $subTotals = BatchProductModelCostMatrixExport::initialTotals();
            $subRutin = 0; $subBiaya = 0; $subPpn = 0; $subGrand = 0;

            foreach ($vRows as $r) {
                $subAc = $r['subtotal_ac'];
                $subKop = $r['subtotal_kopling'];
                $subRem = $r['subtotal_rem'];
                $rutin = $subAc + $subKop + $subRem + $r['ban'] + $r['oli'] + $r['aki'] + $r['suspensi'] + $r['mesin'] + $r['jasa'] + $r['sparepart'];
                $totalBiaya = $rutin + $r['asuransi'];
                $grand = $totalBiaya + $r['ppn'];

                $subJobs += $r['job_count'];
                $subRutin += $rutin;
                $subBiaya += $totalBiaya;
                $subPpn += $r['ppn'];
                $subGrand += $grand;

                foreach ($subTotals as $k => $oldVal) {
                    if ($k !== 'jobs') {
                        $subTotals[$k] += ($r[$k] ?? 0);
                    }
                }

                $rows[] = [
                    $itemNo++,
                    $r['customer'],
                    $r['nopol'],
                    $r['chassis'],
                    $r['model'],
                    (string)$r['thn_mobil'],
                    $r['first_job'] ? date('d-m-Y', strtotime($r['first_job'])) : '-',
                    $r['last_job'] ? date('d-m-Y', strtotime($r['last_job'])) : '-',
                    $r['job_count'],
                    // AC
                    $r['ac_mag_clutch'], $r['ac_evaporator'], $r['ac_condensor'], $r['ac_freon'], $r['ac_expansi'], $r['ac_compressor'], $r['ac_filter'], $r['ac_service'], $subAc,
                    // Kopling
                    $r['kop_disc'], $r['kop_cover'], $r['kop_bearing'], $r['kop_cable'], $r['kop_overhaul'], $subKop,
                    // Rem
                    $r['rem_pad'], $r['rem_shoe'], $r['rem_disc'], $r['rem_tromol'], $r['rem_bubut'], $r['rem_service'], $subRem,
                    // Other Routine
                    $r['ban'], $r['oli'], $r['aki'], $r['suspensi'], $r['mesin'], $r['jasa'], $r['sparepart'],
                    // Totals
                    $r['asuransi'], $rutin, $totalBiaya, $r['ppn'], $grand
                ];
                $currentRow++;
            }
            $endDataRow = $currentRow - 1;

            // 3. SUBTOTAL ROW
            $subtotalRowNumber = $currentRow;
            $rows[] = [
                "SUBTOTAL MODEL $modelIndex: {$modelName} ({$unitCount} Unit)", '', '', '', '', '', '', '',
                $subJobs,
                // AC
                $subTotals['ac_mag_clutch'], $subTotals['ac_evaporator'], $subTotals['ac_condensor'], $subTotals['ac_freon'], $subTotals['ac_expansi'], $subTotals['ac_compressor'], $subTotals['ac_filter'], $subTotals['ac_service'], $subTotals['subtotal_ac'],
                // Kopling
                $subTotals['kop_disc'], $subTotals['kop_cover'], $subTotals['kop_bearing'], $subTotals['kop_cable'], $subTotals['kop_overhaul'], $subTotals['subtotal_kopling'],
                // Rem
                $subTotals['rem_pad'], $subTotals['rem_shoe'], $subTotals['rem_disc'], $subTotals['rem_tromol'], $subTotals['rem_bubut'], $subTotals['rem_service'], $subTotals['subtotal_rem'],
                // Other Routine
                $subTotals['ban'], $subTotals['oli'], $subTotals['aki'], $subTotals['suspensi'], $subTotals['mesin'], $subTotals['jasa'], $subTotals['sparepart'],
                // Totals
                $subTotals['asuransi'], $subRutin, $subBiaya, $subPpn, $subGrand
            ];
            $currentRow++;

            // 4. SPACER ROW
            $rows[] = array_fill(0, 43, '');
            $currentRow++;

            $this->sectionRanges[] = [
                'banner' => $bannerRowNumber,
                'data_start' => $startDataRow,
                'data_end' => $endDataRow,
                'subtotal' => $subtotalRowNumber
            ];

            $overallJobs += $subJobs;
            $overallRutin += $subRutin;
            $overallBiaya += $subBiaya;
            $overallPpn += $subPpn;
            $overallGrand += $subGrand;
            foreach ($overallTotals as $k => $oldVal) {
                if ($k !== 'jobs') {
                    $overallTotals[$k] += $subTotals[$k];
                }
            }

            $modelIndex++;
        }

        // 5. GRAND TOTAL FOOTER
        $this->grandTotalRow = $currentRow;
        $rows[] = [
            'GRAND TOTAL KESELURUHAN (' . $overallUnits . ' UNIT ARMADA | ' . count($this->sectionRanges) . ' MODEL)',
            '', '', '', '', '', '', '',
            $overallJobs,
            // AC
            $overallTotals['ac_mag_clutch'], $overallTotals['ac_evaporator'], $overallTotals['ac_condensor'], $overallTotals['ac_freon'], $overallTotals['ac_expansi'], $overallTotals['ac_compressor'], $overallTotals['ac_filter'], $overallTotals['ac_service'], $overallTotals['subtotal_ac'],
            // Kopling
            $overallTotals['kop_disc'], $overallTotals['kop_cover'], $overallTotals['kop_bearing'], $overallTotals['kop_cable'], $overallTotals['kop_overhaul'], $overallTotals['subtotal_kopling'],
            // Rem
            $overallTotals['rem_pad'], $overallTotals['rem_shoe'], $overallTotals['rem_disc'], $overallTotals['rem_tromol'], $overallTotals['rem_bubut'], $overallTotals['rem_service'], $overallTotals['subtotal_rem'],
            // Other Routine
            $overallTotals['ban'], $overallTotals['oli'], $overallTotals['aki'], $overallTotals['suspensi'], $overallTotals['mesin'], $overallTotals['jasa'], $overallTotals['sparepart'],
            // Totals
            $overallTotals['asuransi'], $overallRutin, $overallBiaya, $overallPpn, $overallGrand
        ];

        return collect($rows);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function(AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setShowSummaryBelow(true);

                // Freeze panes at Column J so Identification stays pinned
                $sheet->freezePane('J3');

                // Row Heights
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getRowDimension(2)->setRowHeight(38);

                // Alignment & Text Wrapping
                $sheet->getStyle('A1:AQ2')->applyFromArray([
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'wrapText' => true
                    ]
                ]);

                // Vertical Merges (Cols A to I, AF to AQ)
                foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'AF', 'AG', 'AH', 'AI', 'AJ', 'AK', 'AL', 'AM', 'AN', 'AO', 'AP', 'AQ'] as $col) {
                    $sheet->mergeCells("{$col}1:{$col}2");
                    $sheet->getStyle("{$col}1:{$col}2")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                    ]);
                }

                // Horizontal Merges for Groups
                // 1. AC Group (J1:R1)
                $sheet->mergeCells('J1:R1');
                $sheet->getStyle('J1:R1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0284C7']],
                ]);
                $sheet->getStyle('J2:Q2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0369A1']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0F2FE']],
                ]);
                $sheet->getStyle('R2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0C4A6E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BAE6FD']],
                ]);

                // 2. Kopling Group (S1:X1)
                $sheet->mergeCells('S1:X1');
                $sheet->getStyle('S1:X1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
                ]);
                $sheet->getStyle('S2:W2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '3730A3']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2FF']],
                ]);
                $sheet->getStyle('X2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '312E81']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C7D2FE']],
                ]);

                // 3. Rem Group (Y1:AE1)
                $sheet->mergeCells('Y1:AE1');
                $sheet->getStyle('Y1:AE1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']],
                ]);
                $sheet->getStyle('Y2:AD2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '92400E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
                ]);
                $sheet->getStyle('AE2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '78350F']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FDE68A']],
                ]);

                // Highlight Asuransi Header (AM1:AM2) Crimson Red
                $sheet->getStyle('AM1:AM2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BE123C']],
                ]);

                // Section Styling - Merge only over identification columns A to I so text doesn't disappear
                foreach ($this->sectionRanges as $sec) {
                    $b = $sec['banner'];
                    $sub = $sec['subtotal'];

                    $sheet->mergeCells("A{$b}:I{$b}");
                    $sheet->getStyle("A{$b}:AQ{$b}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '312E81']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT]
                    ]);
                    $sheet->getRowDimension($b)->setRowHeight(26);

                    for ($r = $sec['data_start']; $r <= $sec['data_end']; $r++) {
                        $sheet->getRowDimension($r)->setOutlineLevel(1)->setVisible(true);
                    }

                    $sheet->mergeCells("A{$sub}:H{$sub}");
                    $sheet->getStyle("A{$sub}:AQ{$sub}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '1E293B']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2FF']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                            'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '6366F1']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($sub)->setRowHeight(22);
                }

                $gt = $this->grandTotalRow;
                if ($gt > 0) {
                    $sheet->mergeCells("A{$gt}:H{$gt}");
                    $sheet->getStyle("A{$gt}:AQ{$gt}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
                        'borders' => [
                            'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '475569']],
                            'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => 'FFFFFF']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getRowDimension($gt)->setRowHeight(26);
                }

                $sheet->getStyle('I3:AQ' . ($gt > 0 ? $gt : 100))->getNumberFormat()->setFormatCode('#,##0');
            }
        ];
    }
}

/**
 * Sheet 5: Ringkasan Analisis Per Customer (2-Tier Header with Freeze Panes)
 */
class BatchProductMatrixCustomerSummarySheet implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle, WithEvents
{
    protected $data;

    public function __construct($data)
    {
        $this->data = $data;
    }

    public function title(): string
    {
        return 'Ringkasan Customer';
    }

    public function headings(): array
    {
        return [
            // Row 1: Super Headers
            [
                'No', 'Nama Customer', 'Total Unit Mobil', 'Total Transaksi Job',
                'SISTEM AC & PENDINGIN', '', '', '', '', '', '', '', '',
                'SISTEM KOPLING & TRANSMISI', '', '', '', '', '',
                'SISTEM REM', '', '', '', '', '', '',
                'Ban Luar & Roda (Rp)', 'Oli & Pelumas (Rp)', 'Aki / Accu (Rp)',
                'Suspensi & Kaki-kaki (Rp)', 'Mesin & Pengapian (Rp)', 'Jasa / Service Rutin (Rp)', 'Sparepart Lainnya (Rp)',
                'Asuransi Mandiri / Insiden (Rp)', 'Subtotal Mnt Rutin (Excl. Asr) (Rp)', 'Total Biaya (Inc. Asr) (Rp)',
                'PPN (Rp)', 'Grand Total (Rp)', 'Porsi Asuransi (%)'
            ],
            // Row 2: Sub-Headers
            [
                '', '', '', '',
                'Magnetic Clutch (Rp)', 'Evaporator (Rp)', 'Condensor (Rp)', 'Freon & Oli AC (Rp)', 'Expansion Valve (Rp)', 'Compressor (Rp)', 'Filter AC / Kabin (Rp)', 'Service AC & Blower (Rp)', 'Subtotal AC (Rp)',
                'Disc Clutch / Plat (Rp)', 'Cover Clutch / Dekrup (Rp)', 'Release Bearing / Deklaher (Rp)', 'Cable Clutch / Kabel (Rp)', 'Jasa Ganti / Overhaul (Rp)', 'Subtotal Kopling (Rp)',
                'Brake Pad / Kampas Rem (Rp)', 'Brake Shoe / Tromol Blkg (Rp)', 'Disc Brake / Rotor (Rp)', 'Tromol / Drum (Rp)', 'Bubut Disc / Rematch (Rp)', 'Service Rem (Rp)', 'Subtotal Rem (Rp)',
                '', '', '', '', '', '', '',
                '', '', '', '', '', ''
            ]
        ];
    }

    public function collection()
    {
        $rows = [];
        $no = 1;

        $totUnits = 0; $totJobs = 0;
        $totTotals = BatchProductModelCostMatrixExport::initialTotals();
        $totRutin = 0; $totBiaya = 0; $totPpn = 0; $totGrand = 0;

        foreach ($this->data as $r) {
            $unitCount = count($r['vehicles']);
            $subAc = $r['subtotal_ac'];
            $subKop = $r['subtotal_kopling'];
            $subRem = $r['subtotal_rem'];
            $rutin = $subAc + $subKop + $subRem + $r['ban'] + $r['oli'] + $r['aki'] + $r['suspensi'] + $r['mesin'] + $r['jasa'] + $r['sparepart'];
            $totalBiaya = $rutin + $r['asuransi'];
            $grand = $totalBiaya + $r['ppn'];

            $asrRatio = $grand > 0 ? round(($r['asuransi'] / $grand) * 100, 2) . '%' : '0%';

            $totUnits += $unitCount;
            $totJobs += $r['job_count'];
            $totRutin += $rutin;
            $totBiaya += $totalBiaya;
            $totPpn += $r['ppn'];
            $totGrand += $grand;

            foreach ($totTotals as $k => $oldVal) {
                if ($k !== 'jobs') {
                    $totTotals[$k] += ($r[$k] ?? 0);
                }
            }

            $rows[] = [
                $no++,
                $r['customer'],
                $unitCount,
                $r['job_count'],
                // AC
                $r['ac_mag_clutch'], $r['ac_evaporator'], $r['ac_condensor'], $r['ac_freon'], $r['ac_expansi'], $r['ac_compressor'], $r['ac_filter'], $r['ac_service'], $subAc,
                // Kopling
                $r['kop_disc'], $r['kop_cover'], $r['kop_bearing'], $r['kop_cable'], $r['kop_overhaul'], $subKop,
                // Rem
                $r['rem_pad'], $r['rem_shoe'], $r['rem_disc'], $r['rem_tromol'], $r['rem_bubut'], $r['rem_service'], $subRem,
                // Other Routine
                $r['ban'], $r['oli'], $r['aki'], $r['suspensi'], $r['mesin'], $r['jasa'], $r['sparepart'],
                // Totals
                $r['asuransi'], $rutin, $totalBiaya, $r['ppn'], $grand, $asrRatio
            ];
        }

        $overallRatio = $totGrand > 0 ? round(($totTotals['asuransi'] / $totGrand) * 100, 2) . '%' : '0%';

        $rows[] = [
            'TOTAL',
            count($this->data) . ' Customer',
            $totUnits,
            $totJobs,
            // AC
            $totTotals['ac_mag_clutch'], $totTotals['ac_evaporator'], $totTotals['ac_condensor'], $totTotals['ac_freon'], $totTotals['ac_expansi'], $totTotals['ac_compressor'], $totTotals['ac_filter'], $totTotals['ac_service'], $totTotals['subtotal_ac'],
            // Kopling
            $totTotals['kop_disc'], $totTotals['kop_cover'], $totTotals['kop_bearing'], $totTotals['kop_cable'], $totTotals['kop_overhaul'], $totTotals['subtotal_kopling'],
            // Rem
            $totTotals['rem_pad'], $totTotals['rem_shoe'], $totTotals['rem_disc'], $totTotals['rem_tromol'], $totTotals['rem_bubut'], $totTotals['rem_service'], $totTotals['subtotal_rem'],
            // Other Routine
            $totTotals['ban'], $totTotals['oli'], $totTotals['aki'], $totTotals['suspensi'], $totTotals['mesin'], $totTotals['jasa'], $totTotals['sparepart'],
            // Totals
            $totTotals['asuransi'], $totRutin, $totBiaya, $totPpn, $totGrand, $overallRatio
        ];

        return collect($rows);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function(AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = count($this->data) + 3;

                // Freeze panes at Column E
                $sheet->freezePane('E3');

                // Row Heights
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getRowDimension(2)->setRowHeight(38);

                // Alignment & Text Wrapping
                $sheet->getStyle('A1:AM2')->applyFromArray([
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'wrapText' => true
                    ]
                ]);

                // Vertical Merges (Cols A to D, AA to AM)
                foreach (['A', 'B', 'C', 'D', 'AA', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI', 'AJ', 'AK', 'AL', 'AM'] as $col) {
                    $sheet->mergeCells("{$col}1:{$col}2");
                    $sheet->getStyle("{$col}1:{$col}2")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
                    ]);
                }

                // Horizontal Merges for Groups
                // 1. AC Group (E1:M1)
                $sheet->mergeCells('E1:M1');
                $sheet->getStyle('E1:M1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0284C7']],
                ]);
                $sheet->getStyle('E2:L2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0369A1']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0F2FE']],
                ]);
                $sheet->getStyle('M2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '0C4A6E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BAE6FD']],
                ]);

                // 2. Kopling Group (N1:S1)
                $sheet->mergeCells('N1:S1');
                $sheet->getStyle('N1:S1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
                ]);
                $sheet->getStyle('N2:R2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '3730A3']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2FF']],
                ]);
                $sheet->getStyle('S2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '312E81']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C7D2FE']],
                ]);

                // 3. Rem Group (T1:Z1)
                $sheet->mergeCells('T1:Z1');
                $sheet->getStyle('T1:Z1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']],
                ]);
                $sheet->getStyle('T2:Y2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '92400E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
                ]);
                $sheet->getStyle('Z2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '78350F']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FDE68A']],
                ]);

                // Highlight Asuransi Header (AH1:AH2) Crimson Red
                $sheet->getStyle('AH1:AH2')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BE123C']],
                ]);

                // Total Row Styling
                $sheet->getStyle("A{$lastRow}:AM{$lastRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                    'borders' => [
                        'top' => ['borderStyle' => Border::BORDER_THIN],
                        'bottom' => ['borderStyle' => Border::BORDER_DOUBLE],
                    ],
                ]);

                // Number formatting
                $sheet->getStyle("C3:D{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("E3:AL{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
            }
        ];
    }
}
