<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Mobil;
use App\Models\Htransaksi;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class BatchProductExportController extends Controller
{
    /**
     * Safely parse a date string.
     */
    private function safeParseDate($value, string $format = 'd-m-Y', string $default = ''): string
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

    /**
     * Parse models input from either array or delimiter-separated string.
     */
    private function parseModels($rawModels): array
    {
        if (is_array($rawModels)) {
            $models = $rawModels;
        } elseif (is_string($rawModels)) {
            if (strpos($rawModels, '|||') !== false) {
                $models = explode('|||', $rawModels);
            } else {
                $models = preg_split('/[\r\n;]+/', $rawModels);
            }
        } else {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('trim', $models))));
    }

    /**
     * Display the Batch Product/Model Export UI.
     */
    public function index()
    {
        return view('batch-export-product');
    }

    /**
     * Return preview metrics (model stats, vehicles count, transactions, costs) for selected models.
     */
    public function preview(Request $request)
    {
        $models = $this->parseModels($request->input('models'));
        $start = $request->input('start_date');
        $end = $request->input('end_date');

        if (empty($models)) {
            return response()->json([
                'success' => true,
                'models' => [],
                'totalModels' => 0,
                'totalVehicles' => 0,
                'totalVehiclesWithJobs' => 0,
                'totalTransactions' => 0,
                'subtotalCost' => 0,
                'subtotalCostFormatted' => 'Rp 0',
                'grandTotal' => 0,
                'grandTotalFormatted' => 'Rp 0',
                'totalTax' => 0,
                'totalTaxFormatted' => 'Rp 0'
            ]);
        }

        // Fetch all vehicles belonging to these models
        $vehicles = Mobil::whereIn('model', $models)->get();
        $chassisList = $vehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

        // Build transaction query
        $query = Htransaksi::with(['mobil', 'supplier'])
            ->whereIn('nomor_chassis', $chassisList);

        if ($start && $end) {
            $query->whereBetween('tanggal_job', [$start, $end]);
        } elseif ($start) {
            $query->where('tanggal_job', '>=', $start);
        } elseif ($end) {
            $query->where('tanggal_job', '<=', $end);
        }

        $transactions = $query->get();

        $modelStats = [];
        $subtotalCost = 0;
        $totalTax = 0;
        $grandTotal = 0;

        foreach ($models as $modelName) {
            $mVehicles = $vehicles->filter(function ($v) use ($modelName) {
                return $v->model === $modelName;
            });
            $mChassis = $mVehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

            $mTx = $transactions->filter(function ($t) use ($mChassis) {
                return in_array($t->nomor_chassis, $mChassis);
            });

            $mCost = (float) $mTx->sum('harga_total');
            $mTaxAmount = (float) $mTx->sum('harga_pajak');
            $mGrand = $mCost + $mTaxAmount;

            $mTxVehicles = $mTx->pluck('nomor_chassis')->filter()->unique()->toArray();

            $modelStats[] = [
                'model' => $modelName,
                'exists' => count($mChassis) > 0,
                'vehicle_count' => count($mChassis),
                'vehicles_with_jobs' => count($mTxVehicles),
                'transaction_count' => $mTx->count(),
                'total_cost' => $mCost,
                'total_cost_formatted' => 'Rp ' . number_format($mCost, 0, ',', '.'),
                'total_tax' => $mTaxAmount,
                'total_tax_formatted' => 'Rp ' . number_format($mTaxAmount, 0, ',', '.'),
                'grand_total' => $mGrand,
                'grand_total_formatted' => 'Rp ' . number_format($mGrand, 0, ',', '.'),
                'sample_plates' => $mVehicles->pluck('nomor_polisi')->filter()->unique()->take(5)->implode(', ')
            ];

            $subtotalCost += $mCost;
            $totalTax += $mTaxAmount;
            $grandTotal += $mGrand;
        }

        return response()->json([
            'success' => true,
            'models' => $modelStats,
            'totalModels' => count($models),
            'totalVehicles' => count($chassisList),
            'totalVehiclesWithJobs' => $transactions->pluck('nomor_chassis')->filter()->unique()->count(),
            'totalTransactions' => $transactions->count(),
            'subtotalCost' => (float) $subtotalCost,
            'subtotalCostFormatted' => 'Rp ' . number_format($subtotalCost, 0, ',', '.'),
            'totalTax' => (float) $totalTax,
            'totalTaxFormatted' => 'Rp ' . number_format($totalTax, 0, ',', '.'),
            'grandTotal' => (float) $grandTotal,
            'grandTotalFormatted' => 'Rp ' . number_format($grandTotal, 0, ',', '.')
        ]);
    }

    /**
     * Download multi-product model export (Excel or PDF payload).
     */
    public function download(Request $request)
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $models = $this->parseModels($request->input('models'));
        $start = $request->input('start_date');
        $end = $request->input('end_date');
        $format = $request->input('format', 'xlsx');
        $withTanggalUpdate = $request->boolean('with_tanggal_update', false);
        $type = $request->input('type', 'detail');

        if (empty($models)) {
            return response()->json(['error' => 'Pilih minimal satu model / produk mobil.'], 400);
        }

        if ($type === 'matrix') {
            try {
                $exportClass = new \App\Exports\BatchProductModelCostMatrixExport($models, $start, $end);
                $ext = \Maatwebsite\Excel\Excel::XLSX;
                $filename = 'Batch_Cost_Matrix_Model_' . date('Ymd_His') . '.xlsx';
                return \Maatwebsite\Excel\Facades\Excel::download($exportClass, $filename, $ext);
            } catch (\Exception $e) {
                Log::error("Batch Model Cost Matrix Excel Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
            }
        }

        if ($type === 'summary') {
            if ($format === 'xlsx' || $format === 'csv') {
                try {
                    $exportClass = new \App\Exports\BatchProductModelSummaryExport($models, $start, $end);
                    $ext = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;
                    $filename = 'Batch_Summary_Model_' . date('Ymd_His') . '.' . $format;
                    return \Maatwebsite\Excel\Facades\Excel::download($exportClass, $filename, $ext);
                } catch (\Exception $e) {
                    Log::error("Batch Model Summary Excel Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                    return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
                }
            }

            if ($format === 'json') {
                try {
                    $vehicles = Mobil::whereIn('model', $models)->get();
                    $chassisList = $vehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

                    $query = Htransaksi::with(['mobil'])
                        ->whereIn('nomor_chassis', $chassisList);

                    if ($start && $end) {
                        $query->whereBetween('tanggal_job', [$start, $end]);
                    } elseif ($start) {
                        $query->where('tanggal_job', '>=', $start);
                    } elseif ($end) {
                        $query->where('tanggal_job', '<=', $end);
                    }

                    $transactions = $query->get();

                    $rows = [];
                    $totalVehicles = 0;
                    $totalJobs = 0;
                    $overallCost = 0;
                    $overallTax = 0;
                    $overallGrand = 0;

                    foreach ($models as $modelName) {
                        $mVehicles = $vehicles->filter(function ($v) use ($modelName) {
                            return $v->model === $modelName;
                        });
                        $mChassis = $mVehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

                        $mTx = $transactions->filter(function ($t) use ($mChassis) {
                            return in_array($t->nomor_chassis, $mChassis);
                        });

                        $vCount = count($mChassis);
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
                            'model' => $modelName,
                            'vehicle_count' => $vCount,
                            'job_count' => $mJobCount,
                            'cost' => $mCost,
                            'cost_formatted' => number_format($mCost, 0, ',', '.'),
                            'tax' => $mTax,
                            'tax_formatted' => number_format($mTax, 0, ',', '.'),
                            'grand_total' => $mGrand,
                            'grand_total_formatted' => number_format($mGrand, 0, ',', '.'),
                        ];
                    }

                    return response()->json([
                        'success' => true,
                        'summaryRows' => $rows,
                        'totalModels' => count($models),
                        'totalVehicles' => $totalVehicles,
                        'totalJobs' => $totalJobs,
                        'overallCost' => $overallCost,
                        'overallCostFormatted' => 'Rp ' . number_format($overallCost, 0, ',', '.'),
                        'overallTax' => $overallTax,
                        'overallTaxFormatted' => 'Rp ' . number_format($overallTax, 0, ',', '.'),
                        'overallGrand' => $overallGrand,
                        'overallGrandFormatted' => 'Rp ' . number_format($overallGrand, 0, ',', '.'),
                        'startDate' => $start ? Carbon::parse($start)->format('d-m-Y') : null,
                        'endDate' => $end ? Carbon::parse($end)->format('d-m-Y') : null,
                        'generatedAt' => date('d-m-Y H:i:s'),
                    ]);
                } catch (\Exception $e) {
                    Log::error("Batch Model Summary JSON Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                    return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
                }
            }
        }

        // Detailed Transactions Export
        $vehicles = Mobil::whereIn('model', $models)->get();
        $chassisList = $vehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

        $query = Htransaksi::with(['mobil', 'supplier', 'dtransaksi'])
            ->whereIn('nomor_chassis', $chassisList);

        if ($start && $end) {
            $query->whereBetween('tanggal_job', [$start, $end]);
        } elseif ($start) {
            $query->where('tanggal_job', '>=', $start);
        } elseif ($end) {
            $query->where('tanggal_job', '<=', $end);
        }

        $query->orderBy('tanggal_job', 'desc');

        if ($format === 'xlsx' || $format === 'csv') {
            try {
                $exportClass = new \App\Exports\BatchProductModelTransactionsExport($query, $models, $withTanggalUpdate);
                $ext = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;
                $filename = 'Batch_Transactions_Model_' . date('Ymd_His') . '.' . $format;
                return \Maatwebsite\Excel\Facades\Excel::download($exportClass, $filename, $ext);
            } catch (\Exception $e) {
                Log::error("Batch Model Detail Excel Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
            }
        }

        // Detailed JSON format for Client-Side PDF Generation (pdfMake)
        $transactions = $query->get();

        $modelsData = [];
        $overallTotalCost = 0;
        $overallTotalTax = 0;
        $overallGrandTotal = 0;

        foreach ($models as $modelName) {
            $mSubsetVehicles = $vehicles->filter(function ($v) use ($modelName) {
                return $v->model === $modelName;
            });
            $mChassis = $mSubsetVehicles->pluck('nomor_chassis')->filter()->unique()->toArray();

            $modelTransactions = $transactions->filter(function ($t) use ($mChassis) {
                return in_array($t->nomor_chassis, $mChassis);
            });

            $mCost = (float) $modelTransactions->sum('harga_total');
            $mTax = (float) $modelTransactions->sum('harga_pajak');
            $mGrand = $mCost + $mTax;

            $overallTotalCost += $mCost;
            $overallTotalTax += $mTax;
            $overallGrandTotal += $mGrand;

            $jobsList = [];
            foreach ($modelTransactions as $tx) {
                $items = [];
                if ($tx->dtransaksi && $tx->dtransaksi->count() > 0) {
                    foreach ($tx->dtransaksi as $det) {
                        $items[] = [
                            'product' => $det->product ?? '-',
                            'deskripsi' => $det->deskripsi ?? '-',
                            'jumlah' => $det->jumlah ?? 1,
                            'harga' => (float) ($det->harga ?? 0),
                            'harga_formatted' => number_format((float) ($det->harga ?? 0), 0, ',', '.'),
                        ];
                    }
                }

                $jobsList[] = [
                    'nomor_job' => $tx->nomor_job ?? '-',
                    'tanggal_job' => $this->safeParseDate($tx->tanggal_job),
                    'nomor_polisi' => $tx->mobil->nomor_polisi ?? '-',
                    'nomor_chassis' => $tx->nomor_chassis ?? '-',
                    'posisi_km' => $tx->posisi_km ?? '-',
                    'tipe' => $tx->is_internal ? 'Internal' : 'External',
                    'supplier' => ($tx->supplier->kode_supplier ?? '-') . ' - ' . ($tx->supplier->nama_supplier ?? '-'),
                    'harga_total' => (float) ($tx->harga_total ?? 0),
                    'harga_total_formatted' => number_format((float) ($tx->harga_total ?? 0), 0, ',', '.'),
                    'harga_pajak' => (float) ($tx->harga_pajak ?? 0),
                    'harga_pajak_formatted' => number_format((float) ($tx->harga_pajak ?? 0), 0, ',', '.'),
                    'grand_total' => (float) (($tx->harga_total ?? 0) + ($tx->harga_pajak ?? 0)),
                    'grand_total_formatted' => number_format((float) (($tx->harga_total ?? 0) + ($tx->harga_pajak ?? 0)), 0, ',', '.'),
                    'items' => $items,
                ];
            }

            $modelsData[] = [
                'model' => $modelName,
                'vehicle_count' => count($mChassis),
                'job_count' => count($jobsList),
                'cost' => $mCost,
                'cost_formatted' => 'Rp ' . number_format($mCost, 0, ',', '.'),
                'tax' => $mTax,
                'tax_formatted' => 'Rp ' . number_format($mTax, 0, ',', '.'),
                'grand_total' => $mGrand,
                'grand_total_formatted' => 'Rp ' . number_format($mGrand, 0, ',', '.'),
                'jobs' => $jobsList
            ];
        }

        return response()->json([
            'success' => true,
            'modelsData' => $modelsData,
            'totalModels' => count($models),
            'totalVehicles' => $vehicles->count(),
            'totalTransactions' => $transactions->count(),
            'overallCost' => $overallTotalCost,
            'overallCostFormatted' => 'Rp ' . number_format($overallTotalCost, 0, ',', '.'),
            'overallTax' => $overallTotalTax,
            'overallTaxFormatted' => 'Rp ' . number_format($overallTotalTax, 0, ',', '.'),
            'overallGrand' => $overallGrandTotal,
            'overallGrandFormatted' => 'Rp ' . number_format($overallGrandTotal, 0, ',', '.'),
            'startDate' => $start ? Carbon::parse($start)->format('d-m-Y') : null,
            'endDate' => $end ? Carbon::parse($end)->format('d-m-Y') : null,
            'generatedAt' => date('d-m-Y H:i:s'),
        ]);
    }
}
