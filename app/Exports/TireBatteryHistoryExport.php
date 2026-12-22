<?php

namespace App\Exports;

use App\Models\TireBatteryHistory;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TireBatteryHistoryExport implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles
{
    protected $query;
    protected string $type;

    public function __construct($query, string $type = TireBatteryHistory::TYPE_BAN)
    {
        $this->query = $query;
        $this->type = $type;
    }

    public function headings(): array
    {
        $isBan = $this->type === TireBatteryHistory::TYPE_BAN;

        return [
            'No',
            'Tanggal',
            'Nomor Polisi',
            'Nomor Chassis',
            'Model',
            'KM',
            $isBan ? 'Posisi / Produk Ban' : 'Posisi / Produk Aki',
            'Brand',
            'Code',
            'Keterangan',
            'Source',
        ];
    }

    public function collection()
    {
        $rows = $this->query->get();
        $out = [];
        $no = 1;

        foreach ($rows as $r) {
            $out[] = array_map([$this, 'sanitizeCell'], [
                $no++,
                $r->transaction_date ? Carbon::parse($r->transaction_date)->format('d-m-Y') : '-',
                $r->nomor_polisi ?: '-',
                $r->nomor_chassis ?: '-',
                $r->model ?: '-',
                (int) ($r->posisi_km ?? 0),
                $r->position_or_product ?: '-',
                $r->brand ?: '-',
                $r->code ?: '-',
                $r->note ?: '-',
                $r->source === 'odoo' ? 'Odoo' : 'Legacy Rentcar',
            ]);
        }

        return collect($out);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }

    protected function sanitizeCell(mixed $value): mixed
    {
        if (!is_string($value) || $value === '' || trim($value) === '-') {
            return $value;
        }
        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
