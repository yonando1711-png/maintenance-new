<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Htransaksi extends Model
{
    use HasFactory;

    protected $table = 'htransaksi';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'id_customer',
        'unit_status',
        'nomor_job',
        'tanggal_job',
        'nomor_chassis',
        'nomor_invoice',
        'sup_invoice',
        'tanggal_invoice',
        'pajak',
        'kode_sup',
        'harga_part',
        'harga_oli',
        'harga_lbr',
        'harga_oth',
        'harga_total',
        'harga_pajak',
        'harga_jual',
        'harga_pajak_jual',
        'mtrs',
        'keterangan',
        'kode_servis',
        'nomor_req',
        'posisi_km',
        'nomor_sv',
        'tanggal_close',
        'state',
        'is_internal',
    ];

    public function getNomorChassisAttribute($value)
    {
        return rtrim((string)$value);
    }

    public function dtransaksi()
    {
        return $this->hasMany(Dtransaksi::class, 'nomor_invoice', 'nomor_invoice');
    }

    public function mobil()
    {
        return $this->belongsTo(Mobil::class, 'nomor_chassis', 'nomor_chassis');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'kode_sup', 'kode_supplier');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'id_customer');
    }

    /**
     * Filter to closed/billable maintenance jobs while preserving legacy NULL/empty state rows.
     */
    public function scopeClosed($query)
    {
        $closedStates = ['done', '2binvoiced', 'close'];

        return $query->where(function ($q) use ($closedStates) {
            $q->whereIn('htransaksi.state', $closedStates)
              ->orWhereNull('htransaksi.state')
              ->orWhere('htransaksi.state', '');
        })->where(function ($q) {
            $q->where('htransaksi.state', '!=', 'cancel')
              ->orWhereNull('htransaksi.state');
        });
    }

    /**
     * Summarize closed job counts, maintenance cost, and tax grouped by nomor_chassis.
     */
    public static function summarizeClosedByChassis(array $chassisList, ?string $startDate = null, ?string $endDate = null)
    {
        if (empty($chassisList)) {
            return collect();
        }

        $query = self::closed()->whereIn('nomor_chassis', $chassisList);

        if ($startDate && $endDate) {
            $query->whereBetween('tanggal_job', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->where('tanggal_job', '>=', $startDate);
        } elseif ($endDate) {
            $query->where('tanggal_job', '<=', $endDate);
        }

        return $query
            ->selectRaw('nomor_chassis, COUNT(*) as tx_count, SUM(COALESCE(harga_total, 0)) as total_cost, SUM(COALESCE(harga_pajak, 0)) as total_tax')
            ->groupBy('nomor_chassis')
            ->get()
            ->keyBy('nomor_chassis');
    }

    /**
     * Summarize closed job counts, maintenance cost, and tax grouped by normalized nomor_polisi.
     * Deduplicates by htransaksi.id per plate so duplicate mobil rows (different chassis formats,
     * NBSP suffixes, or duplicate chassis entries) neither drop jobs nor double-count them.
     */
    public static function summarizeClosedByPlates(array $plates, ?string $startDate = null, ?string $endDate = null)
    {
        $normalizedPlates = array_values(array_unique(array_filter(array_map(
            fn($p) => strtoupper(trim((string) $p)),
            $plates
        ))));

        if (empty($normalizedPlates)) {
            return collect();
        }

        $closedStates = ['done', '2binvoiced', 'close'];
        $placeholders = implode(',', array_fill(0, count($normalizedPlates), '?'));

        $distinctPairs = self::query()
            ->from('htransaksi as h2')
            ->join('mobil as m', 'h2.nomor_chassis', '=', 'm.nomor_chassis')
            ->whereRaw("UPPER(TRIM(m.nomor_polisi)) IN ({$placeholders})", $normalizedPlates)
            ->where(function ($q) use ($closedStates) {
                $q->whereIn('h2.state', $closedStates)
                  ->orWhereNull('h2.state')
                  ->orWhere('h2.state', '');
            })
            ->where(function ($q) {
                $q->where('h2.state', '!=', 'cancel')
                  ->orWhereNull('h2.state');
            });

        if ($startDate && $endDate) {
            $distinctPairs->whereBetween('h2.tanggal_job', [$startDate, $endDate]);
        } elseif ($startDate) {
            $distinctPairs->where('h2.tanggal_job', '>=', $startDate);
        } elseif ($endDate) {
            $distinctPairs->where('h2.tanggal_job', '<=', $endDate);
        }

        $distinctPairs->selectRaw('DISTINCT h2.id as h_id, UPPER(TRIM(m.nomor_polisi)) as plate_key');

        return self::query()
            ->from('htransaksi as h')
            ->joinSub($distinctPairs, 'p', function ($join) {
                $join->on('p.h_id', '=', 'h.id');
            })
            ->selectRaw('p.plate_key, COUNT(*) as tx_count, SUM(COALESCE(h.harga_total, 0)) as total_cost, SUM(COALESCE(h.harga_pajak, 0)) as total_tax')
            ->groupBy('p.plate_key')
            ->get()
            ->keyBy('plate_key');
    }
}
