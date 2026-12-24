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
    protected $signature = 'maintenance:sync-odoo {--force : Force full sync from 2025-11-30 without wiping last_sync}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync Maintenance Job Orders, Vendor Bills, Vehicles, and Rental Starts from Odoo';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        if (\App\Support\CutoverControl::isSyncFrozen()) {
            $this->warn('Cutover Sync Freeze is ACTIVE. Skipping maintenance:sync-odoo cleanly.');
            return 0;
        }

        $lockOwner = 'cli_' . getmypid();
        if (!OdooSyncService::acquireSyncLock($lockOwner, 300)) {
            $this->warn('Another Maintenance Odoo sync is currently active. Skipping cleanly.');
            return 0;
        }

        try {
            $isFullSync = (bool) $this->option('force');
            $syncStartedAt = now();
            $this->info('Starting Maintenance Odoo Sync' . ($isFullSync ? ' (FORCE FULL)' : '') . '...');

            $service = new OdooSyncService();
            $limit = 250;
            $totalItems = 0;
            $batch = 0;
            $maxBatches = 1000;

            // Phase 1: Repair Orders
            $offset = 0;
            do {
                OdooSyncService::acquireSyncLock($lockOwner, 300);
                $batch++;
                $result = $service->sync('Scheduled', null, $isFullSync, 'ro', $offset, $limit, false);
                if (empty($result['success'])) {
                    $this->error($result['message'] ?? 'Maintenance RO sync failed.');
                    return 1;
                }
                $batchItems = (int) ($result['items'] ?? 0);
                $totalItems += $batchItems;
                $this->info("RO Batch #{$batch} (offset={$offset}): {$batchItems} items.");

                if (empty($result['hasMore'])) {
                    break;
                }
                $nextOffset = (int) ($result['nextOffset'] ?? ($offset + $limit));
                if ($nextOffset <= $offset) {
                    break;
                }
                $offset = $nextOffset;
            } while ($batch < $maxBatches);

            // Phase 2: Vendor Bills
            $offset = 0;
            do {
                OdooSyncService::acquireSyncLock($lockOwner, 300);
                $batch++;
                $result = $service->sync('Scheduled', null, $isFullSync, 'move', $offset, $limit, false);
                if (empty($result['success'])) {
                    $this->error($result['message'] ?? 'Maintenance Bills sync failed.');
                    return 1;
                }
                $batchItems = (int) ($result['items'] ?? 0);
                $totalItems += $batchItems;
                $this->info("Bills Batch #{$batch} (offset={$offset}): {$batchItems} items.");

                if (empty($result['hasMore'])) {
                    break;
                }
                $nextOffset = (int) ($result['nextOffset'] ?? ($offset + $limit));
                if ($nextOffset <= $offset) {
                    break;
                }
                $offset = $nextOffset;
            } while ($batch < $maxBatches);

            // Phase 3: Vehicles (stock.lot)
            $vehOffset = 0;
            $vehTotal = 0;
            do {
                OdooSyncService::acquireSyncLock($lockOwner, 300);
                $vehRes = $service->syncVehicles('Scheduled', $vehOffset, 500);
                if (empty($vehRes['success'])) {
                    $this->warn('Vehicle sync batch failed: ' . ($vehRes['message'] ?? 'Unknown error'));
                    break;
                }
                $vehTotal += (int) ($vehRes['items'] ?? 0);
                if (empty($vehRes['hasMore'])) {
                    break;
                }
                $vehOffset = (int) ($vehRes['nextOffset'] ?? ($vehOffset + 500));
            } while ($vehOffset < 50000);
            $this->info("Vehicles synced: {$vehTotal}.");

            // Phase 4: Rental Starts & Latest Customer Profile
            OdooSyncService::acquireSyncLock($lockOwner, 300);
            $rentalRes = $service->syncRentalStarts('Scheduled');
            if (!empty($rentalRes['success'])) {
                $this->info('Rental starts synced: ' . ($rentalRes['updated_vehicles'] ?? 0) . ' vehicles.');
            } else {
                $this->warn('Rental starts sync failed: ' . ($rentalRes['message'] ?? 'Unknown error'));
            }

            // Update last_sync only after all phases complete
            $setting = OdooSetting::first();
            if ($setting) {
                $setting->update(['last_sync' => $syncStartedAt]);
            }

            $this->info("Maintenance Odoo Sync completed: {$totalItems} RO/Bill items + {$vehTotal} vehicles across {$batch} batch(es).");
            return 0;
        } finally {
            OdooSyncService::releaseSyncLock($lockOwner);
        }
    }
}
