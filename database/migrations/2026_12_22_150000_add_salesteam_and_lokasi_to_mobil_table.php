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
                if (!Schema::hasColumn('mobil', 'latest_sales_team')) {
                    $table->string('latest_sales_team', 150)->nullable()->after('latest_customer');
                }
                if (!Schema::hasColumn('mobil', 'lokasi_pemakaian')) {
                    $table->string('lokasi_pemakaian', 255)->nullable()->after('latest_sales_team');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mobil')) {
            Schema::table('mobil', function (Blueprint $table) {
                foreach (['lokasi_pemakaian', 'latest_sales_team'] as $col) {
                    if (Schema::hasColumn('mobil', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
