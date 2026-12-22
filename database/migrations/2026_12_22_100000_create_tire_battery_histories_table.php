<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tire_battery_histories')) {
            Schema::create('tire_battery_histories', function (Blueprint $table) {
                $table->id();
                $table->string('source', 20)->default('odoo')->index(); // 'legacy' | 'odoo'
                $table->string('source_key', 80)->unique(); // 'LEGACY:<id>' | 'ODOO:BAN:<id>' | 'ODOO:AKI:<id>'
                $table->string('type', 10)->index(); // 'BAN' | 'AKI'
                $table->date('transaction_date')->nullable()->index();
                $table->string('nomor_polisi', 30)->index();
                $table->string('nomor_chassis', 75)->nullable()->index();
                $table->string('model', 150)->nullable();
                $table->bigInteger('posisi_km')->default(0);
                $table->string('position_or_product', 255)->nullable();
                $table->string('brand', 120)->nullable()->index();
                $table->string('code', 150)->nullable();
                $table->text('note')->nullable();
                $table->unsignedBigInteger('odoo_id')->nullable()->index();
                $table->unsignedBigInteger('odoo_lot_id')->nullable();
                $table->dateTime('odoo_write_date')->nullable();
                $table->timestamps();

                $table->index(['type', 'transaction_date'], 'idx_tbh_type_date');
                $table->index(['type', 'nomor_polisi', 'transaction_date'], 'idx_tbh_type_plate_date');
                $table->index(['type', 'nomor_chassis'], 'idx_tbh_type_chassis');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tire_battery_histories');
    }
};
