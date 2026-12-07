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

class BatchProductModelSummaryExport implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithTitle
{
    protected $models;
    protected $startDate;
    protected $endDate;

    public function __construct(array $models = [], ?string $startDate = null, ?string $endDate = null)
    {
        $this->models = $models;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    public function headings(): array
    {
        return [
            'No',
            'Model / Produk Mobil',
            'Total Unit Kendaraan Terdaftar',
            'Jumlah Transaksi Job',
            'Total Biaya Maintenance (Rp)',
            'Total PPN / Pajak (Rp)',
            'Grand Total (Rp)'
        ];
    }

    public function collection()
    {
        if (empty($this->models)) {
            return collect([]);
        }

        // Fetch all vehicles under the selected models
        $vehicles = Mobil::whereIn('model', $this->models)->get();
        $chassisList = $vehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

        // Query transactions
        $query = Htransaksi::with(['mobil'])
            ->whereIn('nomor_chassis', $chassisList);

        if ($this->startDate && $this->endDate) {
            $query->whereBetween('tanggal_job', [$this->startDate, $this->endDate]);
        } elseif ($this->startDate) {
            $query->where('tanggal_job', '>=', $this->startDate);
        } elseif ($this->endDate) {
            $query->where('tanggal_job', '<=', $this->endDate);
        }

        $transactions = $query->get();

        $rows = [];
        $totalVehicles = 0;
        $totalJobs = 0;
        $overallCost = 0;
        $overallTax = 0;
        $overallGrand = 0;

        $no = 1;
        foreach ($this->models as $modelName) {
            $vSubset = $vehicles->filter(function ($v) use ($modelName) {
                return $v->model === $modelName;
            });
            $vChassis = $vSubset->pluck('nomor_chassis')->filter()->unique()->toArray();

            $mTx = $transactions->filter(function ($t) use ($vChassis) {
                return in_array($t->nomor_chassis, $vChassis);
            });

            $vCount = count($vChassis);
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
                $no++,
                $modelName,
                $vCount,
                $mJobCount,
                $mCost,
                $mTax,
                $mGrand
            ];
        }

        // Append grand total footer row
        $rows[] = [
            'TOTAL',
            count($this->models) . ' Model / Produk',
            $totalVehicles,
            $totalJobs,
            $overallCost,
            $overallTax,
            $overallGrand
        ];

        return collect($rows);
    }

    public function styles(Worksheet $sheet)
    {
        $rowCount = count($this->models) + 2; // headings (row 1) + models + footer

        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1E293B'], // Dark slate
                ],
            ],
            $rowCount => [
                'font' => [
                    'bold' => true,
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F1F5F9'], // Light gray
                ],
            ],
        ];
    }

    public function title(): string
    {
        return 'Summary Model Produk';
    }
}

