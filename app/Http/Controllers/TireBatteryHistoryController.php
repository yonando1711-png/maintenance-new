<?php

namespace App\Http\Controllers;

use App\Exports\TireBatteryHistoryExport;
use App\Models\TireBatteryHistory;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;

class TireBatteryHistoryController extends Controller
{
    public function banIndex(Request $request)
    {
        return $this->renderIndex($request, TireBatteryHistory::TYPE_BAN);
    }

    public function akiIndex(Request $request)
    {
        return $this->renderIndex($request, TireBatteryHistory::TYPE_AKI);
    }

    protected function renderIndex(Request $request, string $type)
    {
        $isBan = $type === TireBatteryHistory::TYPE_BAN;

        $totalRecords = TireBatteryHistory::where('type', $type)->count();
        $odooRecords = TireBatteryHistory::where('type', $type)->where('source', 'odoo')->count();
        $legacyRecords = TireBatteryHistory::where('type', $type)->where('source', 'legacy')->count();
        $uniqueVehicles = TireBatteryHistory::where('type', $type)->distinct('nomor_polisi')->count('nomor_polisi');

        $brands = TireBatteryHistory::where('type', $type)
            ->whereNotNull('brand')
            ->where('brand', '!=', '')
            ->select('brand')
            ->distinct()
            ->orderBy('brand', 'asc')
            ->pluck('brand');

        return view('tire-battery-history', [
            'type' => $type,
            'isBan' => $isBan,
            'pageTitle' => $isBan ? 'History Ban (Tires)' : 'History Aki (Accu)',
            'pageSubtitle' => $isBan
                ? 'Riwayat penggantian ban kendaraan — Legacy Rentcar (< Mei 2025) & Odoo Live (>= Mei 2025)'
                : 'Riwayat penggantian aki/accu kendaraan — Legacy Rentcar (< Mei 2025) & Odoo Live (>= Mei 2025)',
            'totalRecords' => $totalRecords,
            'odooRecords' => $odooRecords,
            'legacyRecords' => $legacyRecords,
            'uniqueVehicles' => $uniqueVehicles,
            'brands' => $brands,
        ]);
    }

    public function data(Request $request)
    {
        $type = strtoupper((string) $request->input('type', TireBatteryHistory::TYPE_BAN));
        if (!in_array($type, [TireBatteryHistory::TYPE_BAN, TireBatteryHistory::TYPE_AKI], true)) {
            $type = TireBatteryHistory::TYPE_BAN;
        }

        $query = $this->buildFilteredQuery($request, $type);
        $recordsTotal = (clone $query)->count();

        // DataTables global search
        $search = trim((string) $request->input('search.value', ''));
        if ($search !== '') {
            $normalizedSearchPlate = TireBatteryHistory::normalizePlate($search);
            $query->where(function ($q) use ($search, $normalizedSearchPlate) {
                $q->where('nomor_polisi', 'like', "%{$search}%")
                    ->orWhere('nomor_chassis', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('position_or_product', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('note', 'like', "%{$search}%");

                if ($normalizedSearchPlate !== '' && $normalizedSearchPlate !== $search) {
                    $q->orWhere('nomor_polisi', 'like', "%{$normalizedSearchPlate}%");
                }
            });
        }

        $recordsFiltered = (clone $query)->count();

        // Ordering
        $orderCol = (int) $request->input('order.0.column', 0);
        $orderDir = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $columns = [
            'transaction_date',
            'nomor_polisi',
            'nomor_chassis',
            'model',
            'posisi_km',
            'position_or_product',
            'brand',
            'code',
            'note',
            'source',
        ];
        $sortBy = $columns[$orderCol] ?? 'transaction_date';
        $query->orderBy($sortBy, $orderDir)->orderBy('id', 'desc');

        $start = max((int) $request->input('start', 0), 0);
        $length = min(max((int) $request->input('length', 25), 1), 500);
        $rows = $query->skip($start)->take($length)->get();

        $data = [];
        foreach ($rows as $row) {
            $data[] = [
                'id' => $row->id,
                'transaction_date' => $row->transaction_date ? Carbon::parse($row->transaction_date)->format('d-m-Y') : '-',
                'nomor_polisi' => $row->nomor_polisi ?: '-',
                'nomor_chassis' => $row->nomor_chassis ?: '-',
                'model' => $row->model ?: '-',
                'posisi_km' => (int) ($row->posisi_km ?? 0),
                'posisi_km_formatted' => number_format((int) ($row->posisi_km ?? 0), 0, ',', '.'),
                'position_or_product' => $row->position_or_product ?: '-',
                'brand' => $row->brand ?: '-',
                'code' => $row->code ?: '-',
                'note' => $row->note ?: '-',
                'source' => $row->source,
                'source_label' => $row->source === 'odoo' ? 'Odoo' : 'Legacy Rentcar',
            ];
        }

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    public function export(Request $request)
    {
        $type = strtoupper((string) $request->input('type', TireBatteryHistory::TYPE_BAN));
        if (!in_array($type, [TireBatteryHistory::TYPE_BAN, TireBatteryHistory::TYPE_AKI], true)) {
            $type = TireBatteryHistory::TYPE_BAN;
        }

        $format = strtolower((string) $request->query('format', 'json'));
        $query = $this->buildFilteredQuery($request, $type);

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $normalizedSearchPlate = TireBatteryHistory::normalizePlate($search);
            $query->where(function ($q) use ($search, $normalizedSearchPlate) {
                $q->where('nomor_polisi', 'like', "%{$search}%")
                    ->orWhere('nomor_chassis', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('position_or_product', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('note', 'like', "%{$search}%");
                if ($normalizedSearchPlate !== '' && $normalizedSearchPlate !== $search) {
                    $q->orWhere('nomor_polisi', 'like', "%{$normalizedSearchPlate}%");
                }
            });
        }

        $query->orderBy('transaction_date', 'desc')->orderBy('id', 'desc');

        if ($format === 'xlsx' || $format === 'csv') {
            try {
                $export = new TireBatteryHistoryExport($query, $type);
                $writer = $format === 'xlsx' ? ExcelWriter::XLSX : ExcelWriter::CSV;
                $filename = $this->buildExportFilename($request, $type, $format);
                return Excel::download($export, $filename, $writer);
            } catch (\Throwable $e) {
                Log::error("TireBatteryHistory Export Error: " . $e->getMessage());
                return response()->json(['error' => 'Export failed.'], 500);
            }
        }

        // JSON payload for client-side pdfMake Print/PDF (cap at 10,000 rows so browser PDF stays responsive)
        $rows = $query->limit(10000)->get()->map(function ($row) {
            return [
                'ref_no' => $row->source === 'odoo'
                    ? ('ODOO-' . ($row->odoo_id ?? $row->id))
                    : str_replace('LEGACY:', 'LEG-', (string) $row->source_key),
                'transaction_date' => $row->transaction_date ? Carbon::parse($row->transaction_date)->format('d-m-Y') : '-',
                'nomor_polisi' => $row->nomor_polisi ?: '-',
                'nomor_chassis' => $row->nomor_chassis ?: '-',
                'model' => $row->model ?: '-',
                'posisi_km' => number_format((int) ($row->posisi_km ?? 0), 0, ',', '.'),
                'position_or_product' => $row->position_or_product ?: '-',
                'brand' => $row->brand ?: '-',
                'code' => $row->code ?: '-',
                'note' => $row->note ?: '',
                'source_label' => $row->source === 'odoo' ? 'Odoo' : 'Legacy',
            ];
        })->values();

        $logoBase64 = null;
        $logoPath = public_path('images/harent-logo-new.png');
        if (is_file($logoPath)) {
            $logoBase64 = 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath));
        }

        $startRaw = trim((string) $request->input('start_date', ''));
        $endRaw = trim((string) $request->input('end_date', ''));
        $formatDisplay = static function (string $d): string {
            if ($d !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                return Carbon::createFromFormat('Y-m-d', $d)->format('d-m-Y');
            }
            return '';
        };
        $startFmt = $formatDisplay($startRaw);
        $endFmt = $formatDisplay($endRaw);
        if ($startFmt !== '' && $endFmt !== '') {
            $dateRangeLabel = "Date From {$startFmt} Till {$endFmt}";
        } elseif ($startFmt !== '') {
            $dateRangeLabel = "Date From {$startFmt}";
        } elseif ($endFmt !== '') {
            $dateRangeLabel = "Date Till {$endFmt}";
        } else {
            $dateRangeLabel = 'Period: All Dates';
        }

        $selectedPlates = $this->parsePlatesInput($request->input('nomor_polisi'));

        return response()->json([
            'type' => $type,
            'title' => $type === TireBatteryHistory::TYPE_BAN ? 'List of Transaction(Tires)' : 'List of Transaction(Accu)',
            'filename' => $this->buildExportFilename($request, $type, 'pdf'),
            'date_range_label' => $dateRangeLabel,
            'date_print' => now()->format('d-m-Y H:i'),
            'logo_base64' => $logoBase64,
            'filters' => [
                'nomor_polisi' => $selectedPlates,
                'nomor_chassis' => $request->input('nomor_chassis', ''),
                'brand' => $request->input('brand', ''),
                'source' => $request->input('source', 'all'),
                'start_date' => $startRaw,
                'end_date' => $endRaw,
            ],
            'data' => $rows,
        ]);
    }

    public function searchPlates(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $type = strtoupper((string) $request->input('type', ''));
        $norm = TireBatteryHistory::normalizePlate($q);

        $query = TireBatteryHistory::select('nomor_polisi')
            ->whereNotNull('nomor_polisi')
            ->where('nomor_polisi', '!=', '');

        if (in_array($type, [TireBatteryHistory::TYPE_BAN, TireBatteryHistory::TYPE_AKI], true)) {
            $query->where('type', $type);
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q, $norm) {
                $sub->where('nomor_polisi', 'like', "%{$q}%");
                if ($norm !== '' && $norm !== $q) {
                    $sub->orWhere('nomor_polisi', 'like', "%{$norm}%");
                }
            });
        }

        $results = $query->groupBy('nomor_polisi')
            ->orderBy('nomor_polisi', 'asc')
            ->limit(25)
            ->pluck('nomor_polisi')
            ->map(fn($p) => ['id' => $p, 'text' => $p])
            ->values();

        return response()->json($results);
    }

    protected function buildFilteredQuery(Request $request, string $type)
    {
        $query = TireBatteryHistory::where('type', $type);

        $source = strtolower((string) $request->input('source', 'all'));
        if (in_array($source, ['odoo', 'legacy'], true)) {
            $query->where('source', $source);
        }

        $startDate = trim((string) $request->input('start_date', ''));
        if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $query->where('transaction_date', '>=', $startDate);
        }

        $endDate = trim((string) $request->input('end_date', ''));
        if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $query->where('transaction_date', '<=', $endDate);
        }

        $plates = $this->parsePlatesInput($request->input('nomor_polisi'));
        if (count($plates) === 1) {
            $query->where('nomor_polisi', 'like', "%{$plates[0]}%");
        } elseif (count($plates) > 1) {
            $query->whereIn('nomor_polisi', $plates);
        }

        $chassis = trim((string) $request->input('nomor_chassis', ''));
        if ($chassis !== '') {
            $query->where('nomor_chassis', 'like', "%{$chassis}%");
        }

        $brand = trim((string) $request->input('brand', ''));
        if ($brand !== '') {
            $query->where('brand', $brand);
        }

        return $query;
    }

    /**
     * Parse single or multi-plate input (array or comma/newline separated string) into normalized unique plates.
     *
     * @return array<int, string>
     */
    protected function parsePlatesInput(mixed $raw): array
    {
        if (empty($raw)) {
            return [];
        }

        $items = is_array($raw)
            ? $raw
            : preg_split('/[\r\n,;]+/', (string) $raw);

        $plates = [];
        foreach ((array) $items as $item) {
            $norm = TireBatteryHistory::normalizePlate((string) $item);
            if ($norm !== '') {
                $plates[$norm] = $norm;
            }
        }

        return array_values($plates);
    }

    protected function buildExportFilename(Request $request, string $type, string $ext): string
    {
        $parts = [$type === TireBatteryHistory::TYPE_BAN ? 'History_Ban' : 'History_Aki'];

        $plates = $this->parsePlatesInput($request->input('nomor_polisi'));
        $chassis = trim((string) $request->input('nomor_chassis', ''));
        if (count($plates) === 1) {
            $parts[] = $plates[0];
        } elseif (count($plates) >= 2 && count($plates) <= 3) {
            $parts[] = implode('_', $plates);
        } elseif (count($plates) > 3) {
            $parts[] = count($plates) . '_Vehicles';
        } elseif ($chassis !== '') {
            $parts[] = 'Chassis_' . $chassis;
        } else {
            $parts[] = 'All';
        }

        $brand = trim((string) $request->input('brand', ''));
        if ($brand !== '') {
            $parts[] = $brand;
        }

        $source = strtolower((string) $request->input('source', 'all'));
        if ($source === 'odoo') {
            $parts[] = 'Odoo';
        } elseif ($source === 'legacy') {
            $parts[] = 'Legacy';
        }

        $startRaw = trim((string) $request->input('start_date', ''));
        $endRaw = trim((string) $request->input('end_date', ''));
        $fmtDate = static function (string $d): string {
            if ($d !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                return Carbon::createFromFormat('Y-m-d', $d)->format('d-m-Y');
            }
            return '';
        };
        $s = $fmtDate($startRaw);
        $e = $fmtDate($endRaw);
        if ($s !== '' && $e !== '') {
            $parts[] = "{$s}_to_{$e}";
        } elseif ($s !== '') {
            $parts[] = "from_{$s}";
        } elseif ($e !== '') {
            $parts[] = "till_{$e}";
        } else {
            $parts[] = now()->format('Ymd');
        }

        $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', implode('_', $parts));
        $base = trim((string) preg_replace('/_+/', '_', (string) $base), '_');

        return $base . '.' . ltrim($ext, '.');
    }
}
