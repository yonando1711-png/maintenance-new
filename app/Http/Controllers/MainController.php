<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;
use App\Models\Htransaksi;
use App\Models\Mobil;
use App\Models\MobilRentalStart;
use Illuminate\Support\Facades\Schema;

class MainController extends Controller
{
    public function index(Request $request)
    {
        // If a specific vehicle is selected, skip the directory and go straight to its transactions
        if ($request->filled('nomor_polisi')) {
            return redirect()->route('maintenance.vehicle.transactions', $request->all());
        }

        // If no specific vehicle is selected, check for other filters
        if (!$request->filled('nama_customer') && !$request->filled('start_date_transaksi') && !$request->filled('end_date_transaksi')) {
            // Default: redirect to transactions (New default)
            return redirect()->route('maintenance.vehicle.transactions');
        }

        $vehicleResults = collect();
        $mobilDetail = null;
        $hasFilters = false;
        $htransaksiQuery = Htransaksi::with(['mobil', 'supplier', 'dtransaksi'])
            ->where(function($q) {
                $q->whereNotIn('state', ['cancel', 'duplicate_odoo', 'reimbursed'])
                  ->orWhereNull('state');
            });

        if ($request->filled('nama_customer')) {
            $customer = Customer::where('kode_customer', $request->nama_customer)->first();
            if ($customer) {
                $htransaksiQuery->where('id_customer', $customer->id);
                $hasFilters = true;
            }
        }

        if ($request->filled('start_date_transaksi') || $request->filled('end_date_transaksi')) {
            if ($request->filled('start_date_transaksi') && $request->filled('end_date_transaksi')) {
                $htransaksiQuery->whereBetween('tanggal_job', [$request->start_date_transaksi, $request->end_date_transaksi]);
            } elseif ($request->filled('start_date_transaksi')) {
                $htransaksiQuery->where('tanggal_job', '>=', $request->start_date_transaksi);
            } elseif ($request->filled('end_date_transaksi')) {
                $htransaksiQuery->where('tanggal_job', '<=', $request->end_date_transaksi);
            }
            $hasFilters = true;
        }

        if ($hasFilters) {
            $selectedCustomer = null;
            $customerID = null;
            if ($request->filled('nama_customer')) {
                $selectedCustomer = Customer::where('kode_customer', $request->nama_customer)->first();
                $customerID = $selectedCustomer?->id;
            }

            // Extract distinct vehicle IDs
            $vehicleIds = $htransaksiQuery->select('nomor_chassis')->distinct()->pluck('nomor_chassis');
            
            // Fetch the vehicles matching those IDs with maintenance summary data
            $vehicles = Mobil::whereIn('nomor_chassis', $vehicleIds)
                ->get()
                ->unique('nomor_chassis')
                ->values();

            // Load per-customer first /OUT/ rental starts when a customer filter is active
            $perCustomerStartsByPlate = [];
            $perCustomerStartsByChassis = [];
            if ($selectedCustomer && Schema::hasTable('mobil_rental_starts') && $vehicles->isNotEmpty()) {
                $plates = $vehicles->map(fn ($v) => strtoupper((string) preg_replace('/\s+/', '', (string) ($v->nomor_polisi ?: $v->nopol))))
                    ->filter()->unique()->values()->all();
                $chassisArr = $vehicles->pluck('nomor_chassis')->filter()->unique()->values()->all();
                $custKode = trim((string) $selectedCustomer->kode_customer);
                $custNama = mb_strtolower(trim((string) $selectedCustomer->nama_customer));

                $rsRows = MobilRentalStart::query()
                    ->where(function ($q) use ($plates, $chassisArr) {
                        if (!empty($plates)) {
                            $q->whereIn('nomor_polisi', $plates);
                        }
                        if (!empty($chassisArr)) {
                            $q->orWhereIn('nomor_chassis', $chassisArr);
                        }
                    })
                    ->where(function ($q) use ($customerID, $custKode, $custNama) {
                        $q->where('id_customer', $customerID);
                        if ($custKode !== '') {
                            $q->orWhere('kode_customer', $custKode);
                        }
                        if ($custNama !== '') {
                            $q->orWhereRaw('LOWER(TRIM(nama_customer)) = ?', [$custNama]);
                        }
                    })
                    ->orderByRaw('CASE WHEN id_customer = ? THEN 0 ELSE 1 END', [$customerID])
                    ->orderBy('first_out_date', 'asc')
                    ->get();

                foreach ($rsRows as $rs) {
                    $pKey = strtoupper((string) preg_replace('/\s+/', '', (string) $rs->nomor_polisi));
                    if ($pKey !== '' && !isset($perCustomerStartsByPlate[$pKey])) {
                        $perCustomerStartsByPlate[$pKey] = $rs;
                    }
                    $cKey = trim((string) $rs->nomor_chassis);
                    if ($cKey !== '' && !isset($perCustomerStartsByChassis[$cKey])) {
                        $perCustomerStartsByChassis[$cKey] = $rs;
                    }
                }
            }

            $vehicleResults = $vehicles
                ->map(function ($vehicle) use ($request, $customerID, $perCustomerStartsByPlate, $perCustomerStartsByChassis) {
                    $baseQuery = Htransaksi::where('nomor_chassis', $vehicle->nomor_chassis)
                        ->where(function($q) {
                            $q->whereNotIn('state', ['cancel', 'duplicate_odoo', 'reimbursed'])
                              ->orWhereNull('state');
                        });
                    
                    if ($customerID) {
                        $baseQuery->where('id_customer', $customerID);
                    }

                    $closedStates = ['done', '2binvoiced', 'close'];
                    $baseQuery->where(function($q) use ($closedStates) {
                        $q->whereIn('state', $closedStates)
                          ->orWhereNull('state')
                          ->orWhere('state', '');
                    });

                    // For Total Cost and Last Job, respect date filters if provided
                    $filteredQuery = clone $baseQuery;
                    if ($request->filled('start_date_transaksi')) {
                        $filteredQuery->where('tanggal_job', '>=', $request->start_date_transaksi);
                    }
                    if ($request->filled('end_date_transaksi')) {
                        $filteredQuery->where('tanggal_job', '<=', $request->end_date_transaksi);
                    }

                    $totalCost = (clone $filteredQuery)->selectRaw('SUM(COALESCE(harga_total, 0) + COALESCE(harga_pajak, 0)) as total')->value('total');
                    
                    // Fetch the absolute last job of the vehicle ignoring date and customer filters
                    $lastJob = Htransaksi::where('nomor_chassis', $vehicle->nomor_chassis)
                        ->where(function($q) {
                            $q->whereNotIn('state', ['cancel', 'duplicate_odoo', 'reimbursed'])
                              ->orWhereNull('state');
                        })
                        ->where(function($q) use ($closedStates) {
                            $q->whereIn('state', $closedStates)
                              ->orWhereNull('state')
                              ->orWhere('state', '');
                        })
                        ->orderBy('tanggal_job', 'DESC')
                        ->orderBy('id', 'DESC')
                        ->first();

                    $vehicle->last_job_date = $lastJob ? $lastJob->tanggal_job : '-';
                    $vehicle->last_job_km = $lastJob ? $lastJob->posisi_km : '-';
                    $vehicle->total_cost = $totalCost ?? 0;

                    if ($customerID) {
                        $plateKey = strtoupper((string) preg_replace('/\s+/', '', (string) ($vehicle->nomor_polisi ?: $vehicle->nopol)));
                        $rs = $perCustomerStartsByPlate[$plateKey] ?? $perCustomerStartsByChassis[$vehicle->nomor_chassis] ?? null;
                        if ($rs) {
                            $vehicle->tanggal_start_sewa = $rs->tanggal_start_sewa;
                            $vehicle->km_start_sewa = $rs->km_start_sewa;
                            $vehicle->rental_reference = $rs->rental_reference;
                        }
                    }

                    if ($customerID) {
                        $statuses = (clone $baseQuery)->whereNotNull('unit_status')->distinct()->pluck('unit_status')->toArray();
                        if (in_array('Ori', $statuses, true)) {
                            $vehicle->unit_status = 'Ori';
                        } elseif (in_array('GS', $statuses, true)) {
                            $vehicle->unit_status = 'GS';
                        } else {
                            $vehicle->unit_status = '-';
                        }
                    } else {
                        $vehicle->unit_status = '-';
                    }

                    return $vehicle;
                });
        }

        return view('main', compact('vehicleResults', 'mobilDetail'));
    }

    public function search(Request $request)
    {
        $results = collect();
        $mobilDetail = null;
        $vehicleResults = collect();

        // If only nama_customer is selected
        if ($request->filled('nama_customer') && !$request->filled('nomor_polisi')) {
            $customer = Customer::where('kode_customer', $request->nama_customer)->first();
            if ($customer) {
                $htransaksiQuery = Htransaksi::with(['mobil', 'supplier', 'dtransaksi'])
                    ->where('id_customer', $customer->id)
                    ->where(function($q) {
                        $q->whereNotIn('state', ['cancel', 'duplicate_odoo', 'reimbursed'])
                          ->orWhereNull('state');
                    });

                if ($request->start_date && $request->end_date) {
                    $htransaksiQuery->whereBetween('tanggal_job', [$request->start_date, $request->end_date]);
                } elseif ($request->start_date) {
                    $htransaksiQuery->where('tanggal_job', '>=', $request->start_date);
                } elseif ($request->end_date) {
                    $htransaksiQuery->where('tanggal_job', '<=', $request->end_date);
                }

                $vehicleIds = $htransaksiQuery->select('nomor_chassis')->distinct()->pluck('nomor_chassis');
                $vehicleResults = Mobil::whereIn('nomor_chassis', $vehicleIds)->get()->unique('nomor_chassis')->values();
            }
        }
        // If both nomor_polisi and nama_customer are selected
        elseif ($request->filled('nama_customer') && $request->filled('nomor_polisi')) {
            $customer = Customer::where('kode_customer', $request->nama_customer)->first();
            $query = Htransaksi::with(['mobil', 'supplier', 'dtransaksi'])
                ->where(function($q) {
                    $q->whereNotIn('state', ['cancel', 'duplicate_odoo', 'reimbursed'])
                      ->orWhereNull('state');
                });
            if ($customer) {
                $query->where('id_customer', $customer->id);
            }

            $query->whereHas('mobil', function ($q) use ($request) {
                $q->where('nomor_polisi', $request->nomor_polisi);
            });

            if ($request->start_date && $request->end_date) {
                $query->whereBetween('tanggal_job', [$request->start_date, $request->end_date]);
            } elseif ($request->start_date) {
                $query->where('tanggal_job', '>=', $request->start_date);
            } elseif ($request->end_date) {
                $query->where('tanggal_job', '<=', $request->end_date);
            }

            $results = $query->get();
            $mobilDetail = Mobil::where('nomor_polisi', $request->nomor_polisi)->first();
        }
        // If only nomor_polisi or other cases
        else {
            $query = Htransaksi::with(['mobil', 'supplier', 'dtransaksi'])
                ->where(function($q) {
                    $q->whereNotIn('state', ['cancel', 'duplicate_odoo', 'reimbursed'])
                      ->orWhereNull('state');
                });
            if ($request->nomor_polisi) {
                $query->whereHas('mobil', function ($q) use ($request) {
                    $q->where('nomor_polisi', $request->nomor_polisi);
                });
                $mobilDetail = Mobil::where('nomor_polisi', $request->nomor_polisi)->first();
            }

            if ($request->start_date && $request->end_date) {
                $query->whereBetween('tanggal_job', [$request->start_date, $request->end_date]);
            } elseif ($request->start_date) {
                $query->where('tanggal_job', '>=', $request->start_date);
            } elseif ($request->end_date) {
                $query->where('tanggal_job', '<=', $request->end_date);
            }

            $results = $query->get();
        }

        return view('main', compact('results', 'mobilDetail', 'vehicleResults'));
    }
}
