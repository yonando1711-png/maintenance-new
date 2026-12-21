<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mobil_rental_starts')) {
            return;
        }

        Schema::create('mobil_rental_starts', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_polisi', 32)->index();
            $table->string('nomor_chassis', 64)->nullable()->index();
            $table->string('customer_key', 64);
            $table->unsignedBigInteger('id_customer')->nullable()->index();
            $table->string('kode_customer', 100)->nullable()->index();
            $table->string('nama_customer', 255)->nullable();
            $table->dateTime('tanggal_start_sewa')->nullable();
            $table->bigInteger('km_start_sewa')->nullable();
            $table->string('rental_reference', 100)->nullable();
            $table->dateTime('first_out_date')->nullable();
            $table->timestamps();

            $table->unique(['nomor_polisi', 'customer_key'], 'uniq_mobil_rental_starts_plate_cust');
            $table->index(['nomor_chassis', 'id_customer'], 'idx_mobil_rental_starts_chassis_cust');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobil_rental_starts');
    }
};
