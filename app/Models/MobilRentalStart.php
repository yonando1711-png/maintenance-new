<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobilRentalStart extends Model
{
    protected $table = 'mobil_rental_starts';

    protected $fillable = [
        'nomor_polisi',
        'nomor_chassis',
        'customer_key',
        'id_customer',
        'kode_customer',
        'nama_customer',
        'tanggal_start_sewa',
        'tanggal_end_sewa',
        'km_start_sewa',
        'rental_reference',
        'first_out_date',
    ];
}
