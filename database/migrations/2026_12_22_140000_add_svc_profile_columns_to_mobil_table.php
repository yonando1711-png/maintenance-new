<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mobil')) {
            Schema::table('mobil', function (Blueprint $table) {
                if (!Schema::hasColumn('mobil', 'tanggal_penyerahan')) {
                    $table->date('tanggal_penyerahan')->nullable()->after('tanggal_pembelian');
                }
                if (!Schema::hasColumn('mobil', 'last_km')) {
                    $table->integer('last_km')->nullable()->after('km_start_sewa');
                }
                if (!Schema::hasColumn('mobil', 'last_km_update_date')) {
                    $table->date('last_km_update_date')->nullable()->after('last_km');
                }
                if (!Schema::hasColumn('mobil', 'latest_customer')) {
                    $table->string('latest_customer', 255)->nullable()->after('rental_reference');
                }
                if (!Schema::hasColumn('mobil', 'latest_start_sewa')) {
                    $table->dateTime('latest_start_sewa')->nullable()->after('latest_customer');
                }
                if (!Schema::hasColumn('mobil', 'latest_end_sewa')) {
                    $table->dateTime('latest_end_sewa')->nullable()->after('latest_start_sewa');
                }
                if (!Schema::hasColumn('mobil', 'latest_km_start_sewa')) {
                    $table->integer('latest_km_start_sewa')->nullable()->after('latest_end_sewa');
                }
            });
        }

        if (Schema::hasTable('mobil_rental_starts')) {
            Schema::table('mobil_rental_starts', function (Blueprint $table) {
                if (!Schema::hasColumn('mobil_rental_starts', 'tanggal_end_sewa')) {
                    $table->dateTime('tanggal_end_sewa')->nullable()->after('tanggal_start_sewa');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mobil')) {
            Schema::table('mobil', function (Blueprint $table) {
                $cols = [
                    'tanggal_penyerahan',
                    'last_km',
                    'last_km_update_date',
                    'latest_customer',
                    'latest_start_sewa',
                    'latest_end_sewa',
                    'latest_km_start_sewa',
                ];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('mobil', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('mobil_rental_starts') && Schema::hasColumn('mobil_rental_starts', 'tanggal_end_sewa')) {
            Schema::table('mobil_rental_starts', function (Blueprint $table) {
                $table->dropColumn('tanggal_end_sewa');
            });
        }
    }
};
