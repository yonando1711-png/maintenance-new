<?php

namespace App\Http\Controllers;

use App\Exports\ServiceReminderExport;
use App\Services\ServiceReminderService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ServiceReminderController extends Controller
{
    public function __construct(
        private readonly ServiceReminderService $reminderService
    ) {}

    public function index(Request $request)
    {
        $dataset = $this->reminderService->buildDataset([
            'scope' => $request->input('scope', 'active'),
        ]);

        return view('service-reminder', [
            'kpis' => $dataset['kpis'],
            'locations' => $dataset['locations'],
            'customers' => $dataset['customers'],
            'models' => $dataset['models'],
        ]);
    }

    public function data(Request $request)
    {
        $orderColIdx = (int) $request->input('order.0.column', 11);
        $orderDir = strtolower((string) $request->input('order.0.dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $columnMap = [
            0 => 'days_until_due',
            1 => 'nomor_polisi',
            2 => 'model',
            3 => 'customer_latest',
            4 => 'lokasi_unit',
            5 => 'user_name',
            6 => 'tanggal_start_sewa',
            7 => 'last_km',
            8 => 'utilisasi_km_bln',
            9 => 'interval_service_km',
            10 => 'reminder_service_months',
            11 => 'next_service_date',
        ];

        $filters = [
            'status' => $request->input('status', ''),
            'lokasi_unit' => $request->input('lokasi_unit', ''),
            'customer' => $request->input('customer', ''),
            'model' => $request->input('model', ''),
            'reminder_months' => $request->input('reminder_months', ''),
            'due_from' => $request->input('due_from', ''),
            'due_to' => $request->input('due_to', ''),
            'scope' => $request->input('scope', 'active'),
            'plates' => $request->input('plates', ''),
            'search' => trim((string) ($request->input('search_custom') ?: $request->input('search.value', ''))),
            'sort_col' => $columnMap[$orderColIdx] ?? 'next_service_date',
            'sort_dir' => $orderDir,
        ];

        $dataset = $this->reminderService->buildDataset($filters);
        $allRows = $dataset['rows'];
        $totalFiltered = count($allRows);

        $start = max((int) $request->input('start', 0), 0);
        $length = min(max((int) $request->input('length', 25), 1), 500);
        $slice = array_slice($allRows, $start, $length);

        $formatted = array_map(function (array $r): array {
            $r['tanggal_penyerahan_fmt'] = $this->fmtDate($r['tanggal_penyerahan']);
            $r['tanggal_start_sewa_fmt'] = $this->fmtDate($r['tanggal_start_sewa']);
            $r['tanggal_last_km_fmt'] = $this->fmtDate($r['tanggal_last_km']);
            $r['last_service_date_fmt'] = $this->fmtDate($r['last_service_date']);
            $r['next_service_date_fmt'] = $this->fmtDate($r['next_service_date']);
            $r['km_start_sewa_fmt'] = $r['km_start_sewa'] !== null ? number_format((int) $r['km_start_sewa'], 0, ',', '.') : '-';
            $r['last_km_fmt'] = $r['last_km'] !== null ? number_format((int) $r['last_km'], 0, ',', '.') : '-';
            $r['utilisasi_fmt'] = $r['utilisasi_km_bln'] !== null ? number_format((int) $r['utilisasi_km_bln'], 0, ',', '.') : '-';
            $r['interval_km_fmt'] = number_format((int) $r['interval_service_km'], 0, ',', '.');
            return $r;
        }, $slice);

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $dataset['kpis']['total'],
            'recordsFiltered' => $totalFiltered,
            'kpis' => $dataset['kpis'],
            'data' => $formatted,
        ]);
    }

    /**
     * Parse uploaded Excel/CSV file and extract all unique valid Indonesian plate numbers.
     */
    public function parseNopolExcel(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
        ]);

        try {
            $file = $request->file('file');
            $spreadsheet = IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getSheet(0);
            $plates = [];

            foreach ($sheet->getRowIterator() as $row) {
                $cellIterator = $row->getCellIterator();
                $cellIterator->setIterateOnlyExistingCells(true);
                foreach ($cellIterator as $cell) {
                    $val = trim((string) $cell->getFormattedValue());
                    if ($val === '' || strlen($val) > 25) {
                        continue;
                    }
                    $norm = preg_replace('/[^A-Z0-9]/', '', strtoupper($val)) ?? '';
                    if (ServiceReminderService::isValidIndonesianPlate($norm)) {
                        $plates[$norm] = true;
                    }
                }
            }

            $list = array_keys($plates);
            return response()->json([
                'success' => true,
                'count' => count($list),
                'plates' => $list,
            ]);
        } catch (\Throwable $e) {
            Log::error('Service Reminder parseNopolExcel error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca file Excel: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function export(Request $request)
    {
        $format = strtolower((string) $request->input('format', 'xlsx'));
        if (!in_array($format, ['xlsx', 'csv'], true)) {
            $format = 'xlsx';
        }

        $filters = [
            'status' => $request->input('status', ''),
            'lokasi_unit' => $request->input('lokasi_unit', ''),
            'customer' => $request->input('customer', ''),
            'model' => $request->input('model', ''),
            'reminder_months' => $request->input('reminder_months', ''),
            'due_from' => $request->input('due_from', ''),
            'due_to' => $request->input('due_to', ''),
            'scope' => $request->input('scope', 'active'),
            'plates' => $request->input('plates', ''),
            'search' => trim((string) $request->input('search_custom', '')),
            'sort_col' => 'next_service_date',
            'sort_dir' => 'asc',
        ];

        $dataset = $this->reminderService->buildDataset($filters);
        $filename = 'Reminder_Service_' . date('Ymd_His') . '.' . $format;

        if ($format === 'csv') {
            $export = new ServiceReminderExport($dataset['rows']);
            return response()->streamDownload(function () use ($export) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $export->headings());
                foreach ($export->generator() as $row) {
                    fputcsv($out, $row);
                }
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        try {
            return Excel::download(new ServiceReminderExport($dataset['rows']), $filename, ExcelWriter::XLSX);
        } catch (\Throwable $e) {
            Log::error('Service Reminder Export Error: ' . $e->getMessage());
            return back()->with('error', 'Gagal export Reminder Service: ' . $e->getMessage());
        }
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
