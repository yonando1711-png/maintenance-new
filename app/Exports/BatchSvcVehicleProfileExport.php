<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BatchSvcVehicleProfileExport implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithTitle, WithColumnFormatting
{
    protected array $profileRows;

    public function __construct(array $profileRows = [])
    {
        $this->profileRows = $profileRows;
    }

    private function sanitizeCell($value)
    {
        if (!is_string($value)) {
            return $value;
        }
        $trimmed = ltrim($value);
        if ($trimmed === '' || $trimmed === '-') {
            return $value;
        }
        if (in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }

    public function headings(): array
    {
        return [
            'No',
            'Lot Serial',
            'Internal Reference',
            'Product (Jenis Mobil)',
            'Tahun Mobil',
            'Tanggal Penyerahan Mobil',
            'Customer Latest',
            'Sales Team',
            'Lokasi Pemakaian',
            'Tgl Start Sewa (Actual Start Rental)',
            'Tgl End Sewa (Actual End Rental)',
            'KM Start Sewa (Latest Customer)',
            'Last KM',
            'Tanggal Last KM',
            'Jumlah Transaksi Job',
            'Total Biaya Maintenance (DPP)',
            'Total PPN',
            'Grand Total Biaya Maintenance',
        ];
    }

    public function collection()
    {
        $rows = [];
        $totalJobs = 0;
        $overallDpp = 0.0;
        $overallPpn = 0.0;
        $overallGrand = 0.0;

        $no = 1;
        foreach ($this->profileRows as $r) {
            $jobs = (int) ($r['transaction_count'] ?? 0);
            $dpp = (float) ($r['total_cost'] ?? 0);
            $ppn = (float) ($r['total_tax'] ?? 0);
            $grand = (float) ($r['grand_total'] ?? ($dpp + $ppn));

            $totalJobs += $jobs;
            $overallDpp += $dpp;
            $overallPpn += $ppn;
            $overallGrand += $grand;

            $rows[] = [
                $no++,
                $this->sanitizeCell((string) ($r['lot_serial'] ?? '-')),
                $this->sanitizeCell((string) ($r['internal_reference'] ?? '-')),
                $this->sanitizeCell((string) ($r['product'] ?? '-')),
                $this->sanitizeCell((string) ($r['tahun_mobil'] ?? '-')),
                $this->sanitizeCell((string) ($r['tanggal_penyerahan_display'] ?? '-')),
                $this->sanitizeCell((string) ($r['customer_latest'] ?? '-')),
                $this->sanitizeCell((string) ($r['sales_team'] ?? '-')),
                $this->sanitizeCell((string) ($r['lokasi_pemakaian'] ?? '-')),
                $this->sanitizeCell((string) ($r['tgl_start_sewa_display'] ?? '-')),
                $this->sanitizeCell((string) ($r['tgl_end_sewa_display'] ?? '-')),
                $r['km_start_sewa'] !== null ? (int) $r['km_start_sewa'] : '-',
                $r['last_km'] !== null ? (int) $r['last_km'] : '-',
                $this->sanitizeCell((string) ($r['tanggal_last_km_display'] ?? '-')),
                $jobs,
                $dpp,
                $ppn,
                $grand,
            ];
        }

        $rows[] = [
            'TOTAL',
            count($this->profileRows) . ' KENDARAAN',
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
            $totalJobs,
            $overallDpp,
            $overallPpn,
            $overallGrand,
        ];

        return collect($rows);
    }

    public function columnFormats(): array
    {
        return [
            'L' => '#,##0',
            'M' => '#,##0',
            'O' => '#,##0',
            'P' => '#,##0',
            'Q' => '#,##0',
            'R' => '#,##0',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow = count($this->profileRows) + 2;

        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1E293B'],
                ],
            ],
            $lastRow => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F1F5F9'],
                ],
            ],
        ];
    }

    public function title(): string
    {
        return 'Vehicle Profile & Cost';
    }
}
