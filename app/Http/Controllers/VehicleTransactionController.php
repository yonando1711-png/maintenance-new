<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;
use App\Models\Htransaksi;
use App\Models\Mobil;

class VehicleTransactionController extends Controller
{
    /**
     * Safely parse a date string, returning formatted date or default value.
     * Handles null, 0000-00-00, and invalid date values.
     */
    private function safeParseDate($value, string $format = 'd-m-Y', string $default = ''): string
    {
        if (empty($value) || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
            return $default;
        }
        try {
            return \Carbon\Carbon::parse($value)->format($format);
        } catch (\Exception $e) {
            return $default;
        }
    }

    private function formatCustomerLabel($transaction): string
    {
        if (!$transaction->customer) {
            return '-';
        }
        $kode = trim((string) ($transaction->customer->kode_customer ?? ''));
        $nama = trim((string) ($transaction->customer->nama_customer ?? ''));
        if ($kode !== '' && $nama !== '') {
            return $kode . ' - ' . $nama;
        }
        return $nama !== '' ? $nama : ($kode !== '' ? $kode : '-');
    }

    private function cleanKeterangan(?string $text): string
    {
        if ($text === null || $text === '') {
            return '-';
        }
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = str_replace("\xC2\xA0", ' ', $decoded);
        $decoded = preg_replace('/[ \t]+/', ' ', $decoded);
        $cleaned = trim((string) $decoded);
        return $cleaned !== '' ? $cleaned : '-';
    }

    public function index(Request $request)
    {
        $mobilDetail = null;
        $nama_customer = $request->nama_customer;
        $nomor_polisi = $request->nomor_polisi;
        $start = $request->start_date_transaksi;
        $end = $request->end_date_transaksi;

        if ($nomor_polisi) {
            $mobilDetail = Mobil::where('nomor_polisi', $nomor_polisi)->first();
        }

        // Get grand totals for all transactions (not just current page)
        $grandTotals = $this->calculateGrandTotals($nama_customer, $nomor_polisi, $start, $end);

        return view('transaksi', compact('mobilDetail', 'nama_customer', 'nomor_polisi', 'grandTotals'));
    }

    public function data(Request $request)
    {
        $nama_customer = $request->nama_customer;
        $nomor_polisi = $request->nomor_polisi;
        $start = $request->start_date_transaksi;
        $end = $request->end_date_transaksi;

        $query = $this->buildTransactionQuery($nama_customer, $nomor_polisi, $start, $end);

        // Get paginated results for DataTables
        $recordsTotal = $query->count();

        // Apply DataTables parameters
        $start_dt = $request->input('start', 0);
        $length = $request->input('length', 50);
        $search = $request->input('search.value', '');

        if ($search) {
            $mobilChassisList = \App\Models\Mobil::where('nomor_polisi', 'like', "%{$search}%")
                ->pluck('nomor_chassis')
                ->filter()
                ->toArray();

            $query->where(function ($q) use ($search, $mobilChassisList) {
                $q->where('nomor_job', 'like', "%{$search}%")
                    ->orWhere('posisi_km', 'like', "%{$search}%")
                    ->orWhere('nomor_chassis', 'like', "%{$search}%")
                    ->orWhere('keterangan', 'like', "%{$search}%");
                
                if (!empty($mobilChassisList)) {
                    $q->orWhereIn('nomor_chassis', $mobilChassisList);
                }
            });
        }

        $recordsFiltered = $query->count();
        $results = $query->skip($start_dt)->take($length)->get();

        // Format data for DataTables
        $data = [];
        foreach ($results as $transaction) {
            $details = $transaction->dtransaksi;

            $customerLabel = $this->formatCustomerLabel($transaction);

            if ($details->count() > 0) {
                // First row with first detail
                $kodeSup = $transaction->kode_sup ?? '';
                $workshopHarent = (strpos($kodeSup, '*INTERNAL') !== false) ? 'Workshop Harent' : '';
                $maintenanceService = (trim($transaction->nomor_sv ?? '') === 'M') ? 'Maintenance' : ($transaction->nomor_sv ?? '');
                
                $data[] = [
                    'nomor_job' => $transaction->nomor_job . ' - ' . ($transaction->supplier->kode_supplier ?? '-') . ' - ' . ($transaction->supplier->nama_supplier ?? '-'),
                    'customer_name' => $customerLabel,
                    'tanggal_job' => $this->safeParseDate($transaction->tanggal_job),
                    'posisi_km' => $transaction->posisi_km,
                    'nomor_chassis' => $transaction->mobil->nomor_chassis ?? '-',
                    'nomor_polisi' => $transaction->mobil->nomor_polisi ?? '-',
                    'tipe' => $transaction->is_internal ? 'Internal' : 'External',
                    'maintenance_service' => $maintenanceService,
                    'workshop_harent' => $workshopHarent,
                    'product' => $details->first()->product ?? '',
                    'deskripsi' => $details->first()->deskripsi ?? '-',
                    'tanggal_part_keluar' => $this->safeParseDate($details->first()->tanggal_part_keluar, 'd-m-Y H:i:s'),
                    'jumlah' => $details->first()->jumlah ?? '-',
                    'harga' => number_format($details->first()->harga ?? 0, 0, ',', '.'),
                    'harga_total' => ($transaction->harga_total ?? 0) != 0 ? number_format($transaction->harga_total, 0, ',', '.') : '-',
                    'harga_pajak' => ($transaction->harga_pajak ?? 0) != 0 ? number_format($transaction->harga_pajak, 0, ',', '.') : '-',
                    'keterangan' => $this->cleanKeterangan($details->first()->keterangan ?? $transaction->keterangan),
                    'tanggal_close' => $this->safeParseDate($transaction->tanggal_close),
                    'is_detail' => false
                ];

                // Additional detail rows
                foreach ($details->skip(1) as $detail) {
                    $isTaxLine = ($detail->note === 'tax');
                    $data[] = [
                        'nomor_job' => '',
                        'customer_name' => '',
                        'tanggal_job' => '',
                        'posisi_km' => '',
                        'nomor_chassis' => '',
                        'nomor_polisi' => '',
                        'tipe' => '',
                        'maintenance_service' => '',
                        'workshop_harent' => '',
                        'product' => $detail->product ?? '',
                        'deskripsi' => $detail->deskripsi ?? '-',
                        'tanggal_part_keluar' => $this->safeParseDate($detail->tanggal_part_keluar, 'd-m-Y H:i:s'),
                        'jumlah' => $isTaxLine ? '' : ($detail->jumlah ?? '-'),
                        'harga' => $isTaxLine ? '' : number_format($detail->harga ?? 0, 0, ',', '.'),
                        'harga_total' => '',
                        'harga_pajak' => $isTaxLine ? number_format($detail->value ?? 0, 0, ',', '.') : '',
                        'keterangan' => '',
                        'tanggal_close' => $this->safeParseDate($transaction->tanggal_close),
                        'is_detail' => true
                    ];
                }
            } else {
                $kodeSup = $transaction->kode_sup ?? '';
                $workshopHarent = (strpos($kodeSup, '*INTERNAL') !== false) ? 'Workshop Harent' : '';
                $maintenanceService = (trim($transaction->nomor_sv ?? '') === 'M') ? 'Maintenance' : ($transaction->nomor_sv ?? '');
                
                $data[] = [
                    'nomor_job' => $transaction->nomor_job . ' - ' . ($transaction->supplier->kode_supplier ?? '-') . ' - ' . ($transaction->supplier->nama_supplier ?? '-'),
                    'customer_name' => $customerLabel,
                    'tanggal_job' => $this->safeParseDate($transaction->tanggal_job),
                    'posisi_km' => $transaction->posisi_km,
                    'nomor_chassis' => $transaction->mobil->nomor_chassis ?? '-',
                    'nomor_polisi' => $transaction->mobil->nomor_polisi ?? '-',
                    'tipe' => $transaction->is_internal ? 'Internal' : 'External',
                    'maintenance_service' => $maintenanceService,
                    'workshop_harent' => $workshopHarent,
                    'product' => '',
                    'deskripsi' => '-',
                    'tanggal_part_keluar' => '',
                    'jumlah' => '-',
                    'harga' => '-',
                    'harga_total' => number_format($transaction->harga_total ?? 0, 0, ',', '.'),
                    'harga_pajak' => number_format($transaction->harga_pajak ?? 0, 0, ',', '.'),
                    'keterangan' => $this->cleanKeterangan($transaction->keterangan),
                    'tanggal_close' => $this->safeParseDate($transaction->tanggal_close),
                    'is_detail' => false
                ];
            }
        }

        return response()->json([
            'draw' => intval($request->input('draw')),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'grandTotals' => $this->calculateGrandTotals($request->nama_customer, $request->nomor_polisi, $request->start_date_transaksi, $request->end_date_transaksi, $search),
            'mobilDetail' => $nomor_polisi ? \App\Models\Mobil::where('nomor_polisi', $nomor_polisi)->first() : null
        ]);
    }

    public function export(Request $request)
    {
        $nama_customer = $request->nama_customer;
        $nomor_polisi = $request->nomor_polisi;
        $start = $request->start_date_transaksi;
        $end = $request->end_date_transaksi;
        $format = $request->query('format', 'json');

        $query = $this->buildTransactionQuery($nama_customer, $nomor_polisi, $start, $end);

        if ($format === 'xlsx' || $format === 'csv') {
            try {
                $withTanggalUpdate = $request->query('tanggal_update') === '1';
                $exportClass = new \App\Exports\VehicleTransactionsExport($query, $withTanggalUpdate);
                $ext = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;
                $filename = $withTanggalUpdate ? "Transactions_With_Tanggal_Update.{$format}" : "Transactions.{$format}";
                return \Maatwebsite\Excel\Facades\Excel::download($exportClass, $filename, $ext);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("Excel Export Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                return response()->json(['error' => 'Export failed. Check logs.'], 500);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Excel Export Throwable: " . $e->getMessage() . "\n" . $e->getTraceAsString());
                return response()->json(['error' => 'Export fatal error. Check logs.'], 500);
            }
        }

        $results = $query->get();

        // Calculate totals for export
        $grandTotal = 0;
        $hargaTotal = 0;
        $hargaPajak = 0;

        $exportData = [];
        foreach ($results as $transaction) {
            $grandTotal += ($transaction->harga_total ?? 0) + ($transaction->harga_pajak ?? 0);
            $hargaTotal += $transaction->harga_total ?? 0;
            $hargaPajak += $transaction->harga_pajak ?? 0;

            $details = $transaction->dtransaksi;

            // Build nomor_job with supplier info (matching view)
            $nomorJobFull = $transaction->nomor_job . ' - ' .
                ($transaction->supplier->kode_supplier ?? '-') . ' - ' .
                ($transaction->supplier->nama_supplier ?? '-');

            // Determine workshop harent
            $kodeSup = $transaction->kode_sup ?? '';
            $workshopHarent = (strpos($kodeSup, '*INTERNAL') !== false) ? 'Workshop Harent' : '';
            
            // Determine maintenance/service
            $nomorSv = $transaction->nomor_sv ?? '';
            $maintenanceService = (trim($nomorSv) === 'M') ? 'Maintenance' : $nomorSv;
            $customerLabel = $this->formatCustomerLabel($transaction);

            if ($details->count() > 0) {
                // First row with first detail
                $exportData[] = [
                    'nomor_job' => $nomorJobFull,
                    'customer_name' => $customerLabel,
                    'tanggal_job' => $this->safeParseDate($transaction->tanggal_job),
                    'posisi_km' => $transaction->posisi_km,
                    'nomor_chassis' => $transaction->mobil->nomor_chassis ?? '-',
                    'nomor_polisi' => $transaction->mobil->nomor_polisi ?? '-',
                    'tipe' => $transaction->is_internal ? 'Internal' : 'External',
                    'workshop_harent' => $workshopHarent,
                    'maintenance_service' => $maintenanceService,
                    'product' => $details->first()->product ?? '',
                    'deskripsi' => $details->first()->deskripsi ?? '-',
                    'tanggal_part_keluar' => $this->safeParseDate($details->first()->tanggal_part_keluar, 'd-m-Y H:i:s'),
                    'jumlah' => $details->first()->jumlah ?? '-',
                    'harga' => $details->first()->harga ?? 0,
                    'harga_total' => $transaction->harga_total ?? 0,
                    'harga_pajak' => $transaction->harga_pajak ?? 0,
                    'keterangan' => $this->cleanKeterangan($details->first()->keterangan ?? $transaction->keterangan),
                    'tanggal_close' => $this->safeParseDate($transaction->tanggal_close),
                    'is_detail' => false
                ];

                // Additional detail rows (skip first)
                foreach ($details->skip(1) as $detail) {
                    $exportData[] = [
                        'nomor_job' => '',
                        'customer_name' => '',
                        'tanggal_job' => '',
                        'posisi_km' => '',
                        'nomor_chassis' => '',
                        'nomor_polisi' => '',
                        'tipe' => '',
                        'workshop_harent' => '',
                        'maintenance_service' => '',
                        'product' => $detail->product ?? '',
                        'deskripsi' => $detail->deskripsi ?? '-',
                        'tanggal_part_keluar' => $this->safeParseDate($detail->tanggal_part_keluar, 'd-m-Y H:i:s'),
                        'jumlah' => $detail->jumlah ?? '-',
                        'harga' => $detail->harga ?? 0,
                        'harga_total' => '',
                        'harga_pajak' => '',
                        'keterangan' => '',
                        'tanggal_close' => $this->safeParseDate($transaction->tanggal_close),
                        'is_detail' => true
                    ];
                }
            } else {
                $exportData[] = [
                    'nomor_job' => $nomorJobFull,
                    'customer_name' => $customerLabel,
                    'tanggal_job' => $this->safeParseDate($transaction->tanggal_job),
                    'posisi_km' => $transaction->posisi_km,
                    'nomor_chassis' => $transaction->mobil->nomor_chassis ?? '-',
                    'nomor_polisi' => $transaction->mobil->nomor_polisi ?? '-',
                    'tipe' => $transaction->is_internal ? 'Internal' : 'External',
                    'workshop_harent' => $workshopHarent,
                    'maintenance_service' => $maintenanceService,
                    'product' => '',
                    'deskripsi' => '-',
                    'tanggal_part_keluar' => '',
                    'jumlah' => '-',
                    'harga' => '-',
                    'harga_total' => $transaction->harga_total ?? 0,
                    'harga_pajak' => $transaction->harga_pajak ?? 0,
                    'keterangan' => $this->cleanKeterangan($transaction->keterangan),
                    'tanggal_close' => $this->safeParseDate($transaction->tanggal_close),
                    'is_detail' => false
                ];
            }
        }

        return response()->json([
            'data' => $exportData,
            'grandTotal' => $grandTotal,
            'hargaTotal' => $hargaTotal,
            'hargaPajak' => $hargaPajak,
            'customer' => $nama_customer,
            'nomor_polisi' => $nomor_polisi,
            'mobilDetail' => $nomor_polisi ? \App\Models\Mobil::where('nomor_polisi', $nomor_polisi)->first() : null
        ]);
    }

    private function buildTransactionQuery($nama_customer, $nomor_polisi, $start, $end)
    {
        $closedStates = ['done', '2binvoiced', 'close'];
        $query = Htransaksi::with(['mobil', 'supplier', 'customer', 'dtransaksi'])
            ->where(function($q) use ($closedStates) {
                $q->whereIn('state', $closedStates)
                  ->orWhereNull('state')
                  ->orWhere('state', '');
            })
            ->where(function($q) {
                $q->where('state', '!=', 'cancel')
                  ->orWhereNull('state');
            });

        if ($nama_customer) {
            $customer = Customer::where('kode_customer', $nama_customer)->first();
            if ($customer) {
                $query->where('id_customer', $customer->id);
            } else {
                return Htransaksi::whereRaw('1 = 0');
            }
        }

        if ($nomor_polisi) {
            $query->whereHas('mobil', function ($q) use ($nomor_polisi) {
                $q->where('nomor_polisi', $nomor_polisi);
            });
        }

        if ($start && $end) {
            $query->whereBetween('tanggal_job', [$start, $end]);
        } elseif ($start) {
            $query->where('tanggal_job', '>=', $start);
        } elseif ($end) {
            $query->where('tanggal_job', '<=', $end);
        }

        $query->orderBy('tanggal_job', 'desc');

        return $query;
    }

    private function calculateGrandTotals($nama_customer, $nomor_polisi, $start, $end, $search = null)
    {
        $closedStates = ['done', '2binvoiced', 'close'];
        $query = Htransaksi::where(function($q) use ($closedStates) {
            $q->whereIn('state', $closedStates)
              ->orWhereNull('state')
              ->orWhere('state', '');
        })->where(function($q) {
            $q->where('state', '!=', 'cancel')
              ->orWhereNull('state');
        });

        if ($nama_customer) {
            $customer = Customer::where('kode_customer', $nama_customer)->first();
            if ($customer) {
                $query->where('id_customer', $customer->id);
            } else {
                return [
                    'hargaPajak' => 0,
                    'grandTotal' => 0,
                ];
            }
        }

        if ($nomor_polisi) {
            $query->whereHas('mobil', function ($q) use ($nomor_polisi) {
                $q->where('nomor_polisi', $nomor_polisi);
            });
        }

        if ($start && $end) {
            $query->whereBetween('tanggal_job', [$start, $end]);
        } elseif ($start) {
            $query->where('tanggal_job', '>=', $start);
        } elseif ($end) {
            $query->where('tanggal_job', '<=', $end);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nomor_job', 'like', "%{$search}%")
                  ->orWhere('nomor_chassis', 'like', "%{$search}%")
                  ->orWhere('keterangan', 'like', "%{$search}%")
                  ->orWhereHas('mobil', function ($mq) use ($search) {
                      $mq->where('nomor_polisi', 'like', "%{$search}%");
                  });
            });
        }

        $totals = $query->selectRaw('
            SUM(harga_total) as total_harga,
            SUM(harga_pajak) as total_pajak,
            SUM(COALESCE(harga_total, 0) + COALESCE(harga_pajak, 0)) as grand_total
        ')->first();

        return [
            'hargaTotal' => (float) ($totals->total_harga ?? 0),
            'hargaPajak' => (float) ($totals->total_pajak ?? 0),
            'grandTotal' => (float) ($totals->grand_total ?? 0),
        ];
    }
}
