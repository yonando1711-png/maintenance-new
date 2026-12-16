<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use App\Models\Mobil;
use App\Models\Htransaksi;

class BatchVehicleSummaryExport implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithTitle
{
    protected $plates;
    protected $startDate;
    protected $endDate;

    public function __construct(array $plates = [], ?string $startDate = null, ?string $endDate = null)
    {
        $this->plates = $plates;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    public function headings(): array
    {
        return [
            'No',
            'Nomor Polisi',
            'Nomor Chassis',
            'Model',
            'Tahun Pembuatan',
            'Warna',
            'Kode Supplier',
            'Jumlah Transaksi Job',
            'Total Biaya Maintenance (Rp)',
            'Total PPN / Pajak (Rp)',
            'Grand Total (Rp)'
        ];
    }

    public function collection()
    {
        if (empty($this->plates)) {
            return collect([]);
        }

        $normalizedPlates = array_values(array_unique(array_map(fn($p) => strtoupper(trim($p)), $this->plates)));
        $platePlaceholders = implode(',', array_fill(0, count($normalizedPlates), '?'));
        $vehicles = Mobil::whereRaw("UPPER(TRIM(nomor_polisi)) IN ({$platePlaceholders})", $normalizedPlates)
            ->get()
            ->keyBy(fn($m) => strtoupper(trim((string) $m->nomor_polisi)));
        $statsByPlate = Htransaksi::summarizeClosedByPlates($this->plates, $this->startDate, $this->endDate);

        $rows = [];
        $totalJobs = 0;
        $overallCost = 0;
        $overallTax = 0;
        $overallGrand = 0;

        $no = 1;
        foreach ($this->plates as $nopol) {
            $plateKey = strtoupper(trim($nopol));
            $v = $vehicles->get($plateKey);
            $stat = $statsByPlate->get($plateKey);

            $vCost = (float) ($stat->total_cost ?? 0);
            $vTax = (float) ($stat->total_tax ?? 0);
            $vGrand = $vCost + $vTax;
            $vJobCount = (int) ($stat->tx_count ?? 0);

            $totalJobs += $vJobCount;
            $overallCost += $vCost;
            $overallTax += $vTax;
            $overallGrand += $vGrand;

            $rows[] = [
                $no++,
                $nopol,
                $v->nomor_chassis ?? '-',
                $v->model ?? '-',
                $v->tahun_pembuatan ?? '-',
                $v->warna ?? '-',
                $v->kode_sup ?? '-',
                $vJobCount,
                $vCost,
                $vTax,
                $vGrand,
            ];
        }

        // Summary row at the bottom
        $rows[] = [
            'TOTAL',
            count($this->plates) . ' KENDARAAN',
            '',
            '',
            '',
            '',
            '',
            $totalJobs . ' JOBS',
            $overallCost,
            $overallTax,
            $overallGrand,
        ];

        return collect($rows);
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow = $sheet->getHighestRow();
        return [
            1 => ['font' => ['bold' => true]],
            $lastRow => ['font' => ['bold' => true]],
        ];
    }

    public function title(): string
    {
        return 'Ringkasan Per Kendaraan';
    }
}
