<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Carbon\Carbon;

class BatchProductModelTransactionsExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    protected $query;
    protected $models;
    protected $includeTanggalUpdate;

    public function __construct($query, array $models = [], bool $includeTanggalUpdate = false)
    {
        $this->query = $query;
        $this->models = $models;
        $this->includeTanggalUpdate = $includeTanggalUpdate;
    }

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

    private function getCategory($desc, $grp = '', $isHeaderAsuransi = false, $note = ''): string
    {
        $d = strtolower($desc ?? '');
        $n = strtolower($note ?? '');
        $g = strtoupper(trim($grp ?? ''));

        if ($isHeaderAsuransi || strpos($d, 'asuransi') !== false || strpos($d, 'klaim') !== false || strpos($d, 'nilai or') !== false || strpos($n, 'asuransi') !== false || strpos($d, 'aswata') !== false || strpos($d, 'bintang tlo') !== false) {
            return 'Asuransi Mandiri / Insiden';
        }
        if (
            strpos($d, 'ban luar') !== false || strpos($d, 'ban dlm') !== false || strpos($d, 'ban dalam') !== false ||
            strpos($d, 'spooring') !== false || strpos($d, 'balancing') !== false || strpos($d, 'tambal ban') !== false ||
            strpos($d, 'tire') !== false || strpos($d, 'tyre') !== false || strpos($d, 'maxmiler') !== false ||
            strpos($d, 'maxpro') !== false || strpos($d, 'gt radial') !== false || strpos($d, 'velg') !== false ||
            strpos($d, 'pentil') !== false || strpos($d, 'rotasi ban') !== false
        ) {
            return 'Ban & Roda';
        }
        if (
            strpos($d, 'accu') !== false || strpos($d, 'aki ') !== false || strpos($d, 'battery') !== false ||
            strpos($d, 'air aki') !== false || strpos($d, 'baterai') !== false
        ) {
            return 'Aki / Battery';
        }
        if (
            strpos($d, 'kampas rem') !== false || strpos($d, 'kanvas rem') !== false || strpos($d, 'brake') !== false ||
            strpos($d, 'pad kit') !== false || strpos($d, 'disc brake') !== false || strpos($d, 'tromol') !== false ||
            strpos($d, 'piringan rem') !== false || strpos($d, 'master rem') !== false || strpos($d, 'caliper') !== false ||
            strpos($d, 'minyak rem') !== false
        ) {
            return 'Sistem Rem';
        }
        if (
            strpos($d, 'kopling') !== false || strpos($d, 'clutch') !== false ||
            strpos($d, 'deklaher') !== false || strpos($d, 'matahari') !== false ||
            strpos($d, 'plat kopling') !== false || strpos($d, 'cover clutch') !== false ||
            strpos($d, 'release bearing') !== false || strpos($d, 'master kopling') !== false ||
            strpos($d, 'transmisi') !== false || strpos($d, 'gearbox') !== false ||
            strpos($d, 'oli gardan') !== false || strpos($d, 'oli transmisi') !== false
        ) {
            return 'Kopling & Transmisi';
        }
        if (
            preg_match('/\b(ac|a\/c|freon|kompresor|compressor|evaporator|kondensor|condenser|blower|filter ac|cabin filter|ekspansi|cuci ac)\b/i', $d) ||
            strpos($d, 'extra fan') !== false || strpos($d, 'ekstra fan') !== false || strpos($d, 'magnetic clutch') !== false
        ) {
            return 'Sistem AC & Pendingin';
        }
        if (
            strpos($d, 'shock') !== false || strpos($d, 'tierod') !== false || strpos($d, 'tie rod') !== false ||
            strpos($d, 'ball joint') !== false || strpos($d, 'bushing') !== false || strpos($d, 'bearing roda') !== false ||
            strpos($d, 'wheel bearing') !== false || strpos($d, 'rack end') !== false || strpos($d, 'link stabilizer') !== false ||
            strpos($d, 'stabilizer') !== false || strpos($d, 'per daun') !== false || strpos($d, 'steering rack') !== false ||
            strpos($d, 'lower arm') !== false || strpos($d, 'upper arm') !== false
        ) {
            return 'Suspensi & Kaki-kaki';
        }
        if (
            strpos($d, 'spark plug') !== false || strpos($d, 'busi') !== false ||
            strpos($d, 'exhaust') !== false || strpos($d, 'knalpot') !== false ||
            strpos($d, 'radiator') !== false || strpos($d, 'water pump') !== false ||
            strpos($d, 'fan belt') !== false || strpos($d, 'timing belt') !== false ||
            strpos($d, 'gasket') !== false || strpos($d, 'cylinder') !== false ||
            strpos($d, 'koil') !== false || strpos($d, 'coil') !== false ||
            strpos($d, 'alternator') !== false || strpos($d, 'dinamo') !== false
        ) {
            return 'Mesin & Pengapian';
        }
        $isFilter = (strpos($d, 'filter') !== false || strpos($d, 'saringan') !== false || strpos($d, 'elm') !== false);
        if (!$isFilter && (
            $g === 'O' || strpos($d, 'oli') !== false || strpos($d, 'oil') !== false ||
            strpos($d, 'pelumas') !== false || strpos($d, 'lubricant') !== false ||
            strpos($d, 'tmo') !== false || strpos($d, 'shell helix') !== false ||
            strpos($d, 'fastron') !== false || strpos($d, 'meditran') !== false ||
            strpos($d, '10w') !== false || strpos($d, '5w') !== false || strpos($d, '15w') !== false || strpos($d, '20w') !== false
        )) {
            return 'Oli & Pelumas';
        }
        if (
            $g === 'L' || strpos($d, 'jasa') !== false || strpos($d, 'service') !== false ||
            strpos($d, 'servis') !== false || strpos($d, 'ongkos') !== false || strpos($d, 'tune up') !== false ||
            preg_match('/^sr\s*\d+/i', $d) || strpos($d, 'berkala') !== false
        ) {
            return 'Jasa / Service';
        }
        return 'Sparepart Lainnya';
    }

    public function headings(): array
    {
        $headings = [
            'Model / Produk Mobil',
            'Customer',
            'Nomor Polisi',
            'Nomor Chassis',
            'Nomor Job',
            'Tanggal Job',
            'Posisi KM',
            'Tipe',
            'Workshop Harent',
            'Maintenance/Service',
            'Product / Sparepart',
            'Deskripsi',
            'Kategori Item',
        ];

        if ($this->includeTanggalUpdate) {
            $headings[] = 'Tanggal Update Spareparts';
        }

        return array_merge($headings, [
            'Jumlah',
            'Harga Satuan (Rp)',
            'Harga Total (Rp)',
            'Harga Pajak (Rp)',
            'Keterangan',
            'Tanggal Close'
        ]);
    }

    public function collection()
    {
        $results = $this->query->with(['customer'])->get();

        // Sort by Model asc, Nomor Polisi asc, Tanggal Job desc
        $results = $results->sortBy([
            fn($a, $b) => strcmp($a->mobil->model ?? '', $b->mobil->model ?? ''),
            fn($a, $b) => strcmp($a->mobil->nomor_polisi ?? '', $b->mobil->nomor_polisi ?? ''),
            fn($a, $b) => strcmp($b->tanggal_job ?? '', $a->tanggal_job ?? ''),
        ]);

        $grandTotal = 0;
        $hargaTotal = 0;
        $hargaPajak = 0;

        $exportData = [];

        foreach ($results as $transaction) {
            $grandTotal += ($transaction->harga_total ?? 0) + ($transaction->harga_pajak ?? 0);
            $hargaTotal += $transaction->harga_total ?? 0;
            $hargaPajak += $transaction->harga_pajak ?? 0;

            $tipe = $transaction->is_internal ? 'Internal' : 'External';
            $details = $transaction->dtransaksi;
            $cust = trim($transaction->customer->nama_customer ?? ($transaction->customer->kode_customer ?? '-'));

            $nomorJobFull = $transaction->nomor_job . ' - ' .
                ($transaction->supplier->kode_supplier ?? '-') . ' - ' .
                ($transaction->supplier->nama_supplier ?? '-');

            $kodeSup = $transaction->kode_sup ?? '';
            $workshopHarent = (strpos($kodeSup, '*INTERNAL') !== false) ? 'Workshop Harent' : '';
            
            $nomorSv = $transaction->nomor_sv ?? '';
            $maintenanceService = (trim($nomorSv) === 'M') ? 'Maintenance' : $nomorSv;

            $ketH = strtolower($transaction->keterangan ?? '');
            $isHeaderAsr = (
                strpos($ketH, 'asuransi') !== false ||
                strpos($ketH, 'aswata') !== false ||
                strpos($ketH, 'bintang tlo') !== false ||
                strpos($ketH, 'nilai or') !== false ||
                strpos($ketH, 'klaim insiden') !== false ||
                strpos($ketH, 'klaim asuransi') !== false
            );

            if ($details && $details->count() > 0) {
                $firstDetail = $details->first();
                $cat = $this->getCategory($firstDetail->deskripsi, $firstDetail->mnt_grp, $isHeaderAsr, $firstDetail->note);

                $firstRow = [
                    $transaction->mobil->model ?? '-',
                    $cust,
                    $transaction->mobil->nomor_polisi ?? '-',
                    $transaction->mobil->nomor_chassis ?? '-',
                    $nomorJobFull,
                    $this->safeParseDate($transaction->tanggal_job),
                    $transaction->posisi_km,
                    $tipe,
                    $workshopHarent,
                    $maintenanceService,
                    $firstDetail->product ?? '',
                    $firstDetail->deskripsi ?? '-',
                    $cat,
                ];

                if ($this->includeTanggalUpdate) {
                    $firstRow[] = $this->safeParseDate($firstDetail->tanggal_part_keluar, 'd-m-Y H:i:s');
                }

                $firstRow = array_merge($firstRow, [
                    $firstDetail->jumlah ?? '-',
                    $firstDetail->harga ?? 0,
                    $transaction->harga_total ?? 0,
                    $transaction->harga_pajak ?? 0,
                    $firstDetail->keterangan ?? ($transaction->keterangan ?? '-'),
                    $this->safeParseDate($transaction->tanggal_close)
                ]);

                $exportData[] = $firstRow;

                // Additional details
                foreach ($details->skip(1) as $detail) {
                    $catSub = $this->getCategory($detail->deskripsi, $detail->mnt_grp, $isHeaderAsr, $detail->note);
                    $row = [
                        $transaction->mobil->model ?? '-',
                        $cust,
                        $transaction->mobil->nomor_polisi ?? '-',
                        $transaction->mobil->nomor_chassis ?? '-',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        $detail->product ?? '',
                        $detail->deskripsi ?? '-',
                        $catSub,
                    ];

                    if ($this->includeTanggalUpdate) {
                        $row[] = $this->safeParseDate($detail->tanggal_part_keluar, 'd-m-Y H:i:s');
                    }

                    $row = array_merge($row, [
                        $detail->jumlah ?? '-',
                        $detail->harga ?? 0,
                        '',
                        '',
                        '',
                        $this->safeParseDate($transaction->tanggal_close)
                    ]);

                    $exportData[] = $row;
                }
            } else {
                $cat = $isHeaderAsr ? 'Asuransi Mandiri / Insiden' : 'Sparepart Lainnya';
                $row = [
                    $transaction->mobil->model ?? '-',
                    $cust,
                    $transaction->mobil->nomor_polisi ?? '-',
                    $transaction->mobil->nomor_chassis ?? '-',
                    $nomorJobFull,
                    $this->safeParseDate($transaction->tanggal_job),
                    $transaction->posisi_km,
                    $tipe,
                    $workshopHarent,
                    $maintenanceService,
                    '',
                    '-',
                    $cat,
                ];

                if ($this->includeTanggalUpdate) {
                    $row[] = '';
                }

                $row = array_merge($row, [
                    '-',
                    '-',
                    $transaction->harga_total ?? 0,
                    $transaction->harga_pajak ?? 0,
                    $transaction->keterangan ?? '-',
                    $this->safeParseDate($transaction->tanggal_close)
                ]);

                $exportData[] = $row;
            }
        }

        // Summary footer row
        $footer = [
            'TOTAL',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
        ];

        if ($this->includeTanggalUpdate) {
            $footer[] = '';
        }

        $footer = array_merge($footer, [
            '',
            '',
            $hargaTotal,
            $hargaPajak,
            '',
            ''
        ]);

        $exportData[] = $footer;

        return collect($exportData);
    }
}
