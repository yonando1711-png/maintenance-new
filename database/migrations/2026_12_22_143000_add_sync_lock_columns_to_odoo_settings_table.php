<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('odoo_settings')) {
            Schema::table('odoo_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('odoo_settings', 'sync_lock_owner')) {
                    $table->string('sync_lock_owner', 64)->nullable()->after('last_sync');
                }
                if (!Schema::hasColumn('odoo_settings', 'sync_lock_until')) {
                    $table->dateTime('sync_lock_until')->nullable()->after('sync_lock_owner');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('odoo_settings')) {
            Schema::table('odoo_settings', function (Blueprint $table) {
                foreach (['sync_lock_owner', 'sync_lock_until'] as $col) {
                    if (Schema::hasColumn('odoo_settings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
