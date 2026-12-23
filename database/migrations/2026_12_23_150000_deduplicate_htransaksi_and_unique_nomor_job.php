<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('htransaksi')) {
            return;
        }

        // 1. Remove exact duplicate nomor_job clone rows (keep the earliest MIN(id) row).
        //    Only touches duplicate Odoo sync clones; all unique & legacy Rentcar rows stay intact.
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("
                DELETE h1 FROM htransaksi h1
                INNER JOIN htransaksi h2
                    ON h1.nomor_job = h2.nomor_job
                   AND h1.id > h2.id
            ");
        } else {
            DB::statement("
                DELETE FROM htransaksi
                WHERE id NOT IN (
                    SELECT min_id FROM (
                        SELECT MIN(id) AS min_id FROM htransaksi GROUP BY nomor_job
                    ) AS kept
                )
            ");
        }

        // 2. Replace non-unique nomor_job index with UNIQUE index so concurrent/retried syncs
        //    can never insert duplicate nomor_job rows again.
        $hasUnique = false;
        $hasNonUnique = false;
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $indexes = DB::select("SHOW INDEX FROM htransaksi WHERE Column_name = 'nomor_job'");
            foreach ($indexes as $idx) {
                if ((int) ($idx->Non_unique ?? 1) === 0) {
                    $hasUnique = true;
                } elseif (($idx->Key_name ?? '') === 'htransaksi_nomor_job_index') {
                    $hasNonUnique = true;
                }
            }
        }

        if (!$hasUnique) {
            Schema::table('htransaksi', function (Blueprint $table) use ($hasNonUnique) {
                if ($hasNonUnique) {
                    $table->dropIndex('htransaksi_nomor_job_index');
                }
                $table->unique('nomor_job', 'htransaksi_nomor_job_unique');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('htransaksi')) {
            return;
        }

        $driver = DB::getDriverName();
        $hasUnique = false;
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $indexes = DB::select("SHOW INDEX FROM htransaksi WHERE Key_name = 'htransaksi_nomor_job_unique'");
            $hasUnique = !empty($indexes);
        }

        if ($hasUnique) {
            Schema::table('htransaksi', function (Blueprint $table) {
                $table->dropUnique('htransaksi_nomor_job_unique');
                $table->index('nomor_job', 'htransaksi_nomor_job_index');
            });
        }
    }
};
