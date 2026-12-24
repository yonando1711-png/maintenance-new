<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('mobil')) {
            return;
        }

        Schema::table('mobil', function (Blueprint $table) {
            if (!Schema::hasColumn('mobil', 'interval_service_km')) {
                $table->unsignedInteger('interval_service_km')->nullable()->after('last_km_update_date');
            }
            if (!Schema::hasColumn('mobil', 'interval_service_months')) {
                $table->unsignedSmallInteger('interval_service_months')->nullable()->after('interval_service_km');
            }
            if (!Schema::hasColumn('mobil', 'user_name')) {
                $table->string('user_name', 150)->nullable()->after('interval_service_months');
            }
            if (!Schema::hasColumn('mobil', 'user_contact')) {
                $table->string('user_contact', 100)->nullable()->after('user_name');
            }
            if (!Schema::hasColumn('mobil', 'lokasi_unit')) {
                $table->string('lokasi_unit', 150)->nullable()->after('lokasi_pemakaian');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('mobil')) {
            return;
        }

        $cols = array_values(array_filter(
            ['interval_service_km', 'interval_service_months', 'user_name', 'user_contact', 'lokasi_unit'],
            fn (string $c) => Schema::hasColumn('mobil', $c)
        ));

        if (!empty($cols)) {
            Schema::table('mobil', function (Blueprint $table) use ($cols) {
                $table->dropColumn($cols);
            });
        }
    }
};
