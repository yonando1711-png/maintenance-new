<?php

namespace App\Console\Commands;

use App\Services\OdooSyncService;
use Illuminate\Console\Command;

class SyncTireBatteryHistory extends Command
{
    protected $signature = 'maintenance:sync-tire-battery';
    protected $description = 'Sync Historical Ban (historical.tire) and Historical Aki (historical.accumulator) from Odoo (>= 2025-05-01)';

    public function handle(): int
    {
        set_time_limit(0);
        $this->info('Starting Odoo Tire & Battery History Sync...');

        $service = new OdooSyncService();
        $result = $service->syncTireBatteryHistory('CLI');

        if (empty($result['success'])) {
            $this->error('Failed: ' . ($result['message'] ?? 'Unknown error'));
            return 1;
        }

        $this->info($result['message']);
        return 0;
    }
}
