<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Mobil extends Model
{
    use HasFactory;

    protected $table = 'mobil';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'nomor_kk',
        'nomor_chassis',
        'nomor_polisi',
        'nopol',
        'model',
        'tahun_pembuatan',
        'warna',
        'nomor_mesin',
        'tanggal_pembelian',
        'tanggal_penyerahan',
        'tanggal_start_sewa',
        'km_start_sewa',
        'last_km',
        'last_km_update_date',
        'interval_service_km',
        'interval_service_months',
        'user_name',
        'user_contact',
        'rental_reference',
        'latest_customer',
        'latest_sales_team',
        'lokasi_pemakaian',
        'lokasi_unit',
        'is_vendor_rent',
        'is_active_sdp',
        'latest_start_sewa',
        'latest_end_sewa',
        'latest_km_start_sewa',
        'kode_sup',
    ];

    public function getNomorChassisAttribute($value)
    {
        return trim((string)$value);
    }

    public function htransaksis()
    {
        return $this->hasMany(Htransaksi::class, 'nomor_chassis', 'nomor_chassis');
    }
}
