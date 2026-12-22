<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TireBatteryHistory extends Model
{
    protected $table = 'tire_battery_histories';

    public const TYPE_BAN = 'BAN';
    public const TYPE_AKI = 'AKI';
    public const ODOO_CUTOFF_DATE = '2025-05-01';

    protected $fillable = [
        'source',
        'source_key',
        'type',
        'transaction_date',
        'nomor_polisi',
        'nomor_chassis',
        'model',
        'posisi_km',
        'position_or_product',
        'brand',
        'code',
        'note',
        'odoo_id',
        'odoo_lot_id',
        'odoo_write_date',
    ];

    protected $casts = [
        'transaction_date' => 'date:Y-m-d',
        'posisi_km' => 'integer',
        'odoo_id' => 'integer',
        'odoo_lot_id' => 'integer',
    ];

    public static function normalizePlate(?string $raw): string
    {
        if (!$raw) {
            return '';
        }
        return strtoupper((string) preg_replace('/[\s\-]+/', '', trim($raw)));
    }
}
