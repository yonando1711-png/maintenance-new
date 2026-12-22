<?php

namespace App\Console\Commands;

use App\Models\TireBatteryHistory;
use App\Services\LegacyTireBatteryImportService;
use Illuminate\Console\Command;

class ImportLegacyTireBatteryCommand extends Command
{
    protected $signature = 'maintenance:import-legacy-ban-aki
                            {file : Path to legacy Rentcar history_ban.sql or .sql.gz file}
                            {--cutoff=2025-05-01 : Only import rows strictly before this YYYY-MM-DD date}';

    protected $description = 'Import legacy Rentcar history_ban.sql (< 2025-05-01) into tire_battery_histories without duplicating Odoo data';

    public function handle(LegacyTireBatteryImportService $service): int
    {
        set_time_limit(0);
        $file = (string) $this->argument('file');
        $cutoff = (string) ($this->option('cutoff') ?: TireBatteryHistory::ODOO_CUTOFF_DATE);

        $this->info("Importing legacy Rentcar history_ban SQL (< {$cutoff}) from: {$file}");

        try {
            $res = $service->importFromSqlFile($file, $cutoff);
            $this->info($res['message']);
            return 0;
        } catch (\Throwable $e) {
            $this->error('Import failed: ' . $e->getMessage());
            return 1;
        }
    }
}
