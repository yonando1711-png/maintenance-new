<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('htransaksi', function (Blueprint $table) {
            if (!Schema::hasColumn('htransaksi', 'unit_status')) {
                $table->string('unit_status', 10)->nullable()->after('id_customer');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('htransaksi', function (Blueprint $table) {
            if (Schema::hasColumn('htransaksi', 'unit_status')) {
                $table->dropColumn('unit_status');
            }
        });
    }
};
