<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\OdooSyncService;

class BackfillUnitStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'maintenance:backfill-unit-status';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill Ori / GS unit_status on htransaksi from Odoo repair orders and rental SO reserved lots';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting Ori / GS unit_status backfill from Odoo...');

        $service = new OdooSyncService();
        $result = $service->backfillUnitStatus();

        if (!$result['success']) {
            $this->error('Failed: ' . $result['message']);
            return 1;
        }

        $this->info($result['message']);
        return 0;
    }
}
