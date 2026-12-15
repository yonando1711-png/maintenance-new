<?php

namespace App\Console\Commands;

use App\Models\OdooSetting;
use App\Services\OdooSyncService;
use Illuminate\Console\Command;

class SyncMaintenanceOdoo extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'maintenance:sync-odoo {--force : Force full sync by resetting last_sync}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync Maintenance Job Orders and Bills from Odoo';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        $isFullSync = (bool) $this->option('force');
        $this->info('Starting Maintenance Odoo Sync' . ($isFullSync ? ' (FORCE FULL)' : '') . '...');

        if ($isFullSync) {
            $setting = OdooSetting::first();
            if ($setting) {
                $setting->update(['last_sync' => null]);
            }
        }

        $service = new OdooSyncService();
        $phase = 'all';
        $offset = 0;
        $limit = 500;
        $totalItems = 0;
        $batch = 0;
        $maxBatches = 500; // Safety ceiling (250,000 rows max per run)

        do {
            $batch++;
            $result = $service->sync('Scheduled', null, $isFullSync, $phase, $offset, $limit);

            if (empty($result['success'])) {
                $this->error($result['message'] ?? 'Maintenance Odoo sync failed.');
                return 1;
            }

            $batchItems = (int) ($result['items'] ?? 0);
            $totalItems += $batchItems;
            $hasMore = !empty($result['hasMore']);
            $nextPhase = (string) ($result['phase'] ?? $phase);
            $nextOffset = (int) ($result['nextOffset'] ?? 0);

            $this->info("Batch #{$batch} (phase={$phase}, offset={$offset}): {$batchItems} items.");

            if (!$hasMore) {
                break;
            }

            // Guard against non-advancing cursor to prevent any infinite loop
            if ($nextPhase === $phase && $nextOffset <= $offset) {
                $this->warn('Sync cursor did not advance; stopping safely.');
                break;
            }

            $phase = $nextPhase;
            $offset = $nextOffset;
        } while ($batch < $maxBatches);

        $this->info("Maintenance Odoo Sync completed: {$totalItems} total items across {$batch} batch(es).");
        return 0;
    }
}
