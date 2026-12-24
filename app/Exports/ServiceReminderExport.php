<?php

namespace App\Exports;

use Carbon\Carbon;
use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ServiceReminderExport implements FromGenerator, WithHeadings, WithColumnWidths, WithStyles, WithTitle
{
    /** @var array<int, array<string, mixed>> */
    private array $rows;

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function title(): string
    {
        return 'Reminder Service';
    }

    public function headings(): array
    {
        return [
            'No',
            'Lot Serial (Nopol)',
            'Product (Jenis Mobil)',
            'Customer Latest',
            'Tanggal Penyerahan',
            'Tgl Start Sewa',
            'KM Start Sewa',
            'Last KM',
            'Tanggal Last KM',
            'Utilisasi (km/bln)',
            'Interval Service KM',
            'Interval Service (bln)',
            'Reminder Service (bln)',
            'Last JO Maintenance',
            'Tgl Last Service',
            'Basis Tanggal',
            'Tgl Next Reminder Service',
            'Sisa Hari',
            'Status',
            'User Name',
            'User Contact',
            'Lokasi Unit',
        ];
    }

    public function generator(): Generator
    {
        $no = 0;
        foreach ($this->rows as $r) {
            $no++;
            $statusLabel = match ($r['status'] ?? 'incomplete') {
                'overdue' => 'Overdue (Terlambat)',
                'due_soon' => 'Due Soon (<= 30 Hari)',
                'scheduled' => 'Scheduled',
                default => 'Data Belum Lengkap',
            };

            yield [
                $no,
                $r['nomor_polisi'],
                $r['model'],
                $r['customer_latest'],
                $this->fmtDate($r['tanggal_penyerahan']),
                $this->fmtDate($r['tanggal_start_sewa']),
                $r['km_start_sewa'] !== null ? (int) $r['km_start_sewa'] : '',
                $r['last_km'] !== null ? (int) $r['last_km'] : '',
                $this->fmtDate($r['tanggal_last_km']),
                $r['utilisasi_km_bln'] !== null ? (int) $r['utilisasi_km_bln'] : '',
                (int) $r['interval_service_km'],
                (int) $r['interval_service_months'],
                (int) $r['reminder_service_months'],
                $r['last_service_jo'] ?: '-',
                $this->fmtDate($r['last_service_date']),
                $r['base_source'],
                $this->fmtDate($r['next_service_date']),
                $r['days_until_due'] !== null ? (int) $r['days_until_due'] : '',
                $statusLabel,
                $r['user_name'] ?: '-',
                $r['user_contact'] ?: '-',
                $r['lokasi_unit'] ?: '-',
            ];
        }
    }

    public function columnWidths(): array
    {
        return [
            'A' => 7,
            'B' => 15,
            'C' => 42,
            'D' => 34,
            'E' => 16,
            'F' => 16,
            'G' => 14,
            'H' => 14,
            'I' => 16,
            'J' => 17,
            'K' => 17,
            'L' => 18,
            'M' => 19,
            'N' => 22,
            'O' => 16,
            'P' => 16,
            'Q' => 22,
            'R' => 12,
            'S' => 22,
            'T' => 22,
            'U' => 18,
            'V' => 18,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
            ],
        ];
    }

    private function fmtDate(?string $dt): string
    {
        if (!$dt) {
            return '-';
        }
        try {
            return Carbon::parse($dt)->format('d-m-Y');
        } catch (\Throwable $e) {
            return $dt;
        }
    }
}
