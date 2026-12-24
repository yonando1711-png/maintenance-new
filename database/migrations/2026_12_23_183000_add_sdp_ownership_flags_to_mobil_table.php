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
            if (!Schema::hasColumn('mobil', 'is_vendor_rent')) {
                $table->boolean('is_vendor_rent')->default(false)->after('lokasi_unit');
            }
            if (!Schema::hasColumn('mobil', 'is_active_sdp')) {
                $table->boolean('is_active_sdp')->nullable()->after('is_vendor_rent');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('mobil')) {
            return;
        }

        $cols = array_values(array_filter(
            ['is_vendor_rent', 'is_active_sdp'],
            fn (string $c) => Schema::hasColumn('mobil', $c)
        ));

        if (!empty($cols)) {
            Schema::table('mobil', function (Blueprint $table) use ($cols) {
                $table->dropColumn($cols);
            });
        }
    }
};
