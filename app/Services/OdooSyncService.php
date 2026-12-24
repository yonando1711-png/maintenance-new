<?php

namespace App\Services;

use App\Models\OdooSetting;
use App\Models\ImportHistory;
use App\Models\Htransaksi;
use App\Models\Dtransaksi;
use App\Models\Mobil;
use App\Models\Customer;
use App\Models\Supplier;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class OdooSyncService
{
    protected $setting;
    protected $url;
    protected $db;
    protected $user;
    protected $apiKey;
    protected $uid = null;
    protected ?array $reimbursableAccountIds = null;

    /**
     * Resolve Odoo account.account IDs for Account 118005 (By Yang Ditagihkan Kembali).
     */
    protected function getReimbursableAccountIds(): array
    {
        if ($this->reimbursableAccountIds !== null) {
            return $this->reimbursableAccountIds;
        }

        $res = $this->odooCall('object', 'execute_kw', [
            $this->db, $this->uid, $this->apiKey,
            'account.account', 'search_read',
            [[['code', '=', '118005']]],
            ['fields' => ['id']],
        ]);

        $ids = [];
        if (($res['success'] ?? false) && is_array($res['result'] ?? null)) {
            foreach ($res['result'] as $acc) {
                $id = (int) ($acc['id'] ?? 0);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        }

        return $this->reimbursableAccountIds = $ids;
    }

    /**
     * Determine whether an Odoo account.move.line is booked to Account 118005
     * (By Yang Ditagihkan Kembali — customer-reimbursable cost).
     */
    protected function isReimbursableBillLine(array $line, array $reimbAccIds): bool
    {
        $acc = $line['account_id'] ?? null;
        $accId = is_array($acc) ? (int) ($acc[0] ?? 0) : (int) $acc;
        if ($accId > 0 && in_array($accId, $reimbAccIds, true)) {
            return true;
        }
        $accName = is_array($acc) ? trim((string) ($acc[1] ?? '')) : '';

        return $accName !== '' && str_starts_with($accName, '118005');
    }

    /**
     * Atomically acquire or renew a MySQL-backed sync lock shared across app & scheduler containers.
     */
    public static function acquireSyncLock(string $owner, int $ttlSeconds = 180): bool
    {
        if (!Schema::hasTable('odoo_settings') || !Schema::hasColumn('odoo_settings', 'sync_lock_until')) {
            return true;
        }

        $now = now();
        $expiresAt = $now->copy()->addSeconds($ttlSeconds);

        $affected = DB::table('odoo_settings')
            ->where(function ($q) use ($now, $owner) {
                $q->whereNull('sync_lock_until')
                    ->orWhere('sync_lock_until', '<', $now)
                    ->orWhere('sync_lock_owner', $owner);
            })
            ->update([
                'sync_lock_owner' => $owner,
                'sync_lock_until' => $expiresAt,
            ]);

        return $affected > 0;
    }

    /**
     * Release the MySQL-backed sync lock if owned by $owner.
     */
    public static function releaseSyncLock(string $owner): void
    {
        if (!Schema::hasTable('odoo_settings') || !Schema::hasColumn('odoo_settings', 'sync_lock_until')) {
            return;
        }

        DB::table('odoo_settings')
            ->where('sync_lock_owner', $owner)
            ->update([
                'sync_lock_owner' => null,
                'sync_lock_until' => null,
            ]);
    }

    /**
     * Check whether a different owner currently holds an unexpired sync lock.
     */
    public static function isSyncLockedByOther(?string $owner = null): bool
    {
        if (!Schema::hasTable('odoo_settings') || !Schema::hasColumn('odoo_settings', 'sync_lock_until')) {
            return false;
        }

        $setting = DB::table('odoo_settings')
            ->select(['sync_lock_owner', 'sync_lock_until'])
            ->first();

        if (!$setting || empty($setting->sync_lock_until)) {
            return false;
        }

        $lockUntil = Carbon::parse($setting->sync_lock_until);
        if ($lockUntil->isPast()) {
            return false;
        }

        return $owner === null || $setting->sync_lock_owner !== $owner;
    }

    public function __construct()
    {
        $this->setting = OdooSetting::first();
        if ($this->setting) {
            $this->url = $this->setting->odoo_url;
            $this->db = $this->setting->database;
            $this->user = $this->setting->user_email;
            $this->apiKey = $this->setting->api_key;
        }
    }

    public function sync($sourceType = 'Manual', $targetJo = null, $isFullSync = false, $phase = 'all', $offset = 0, $limit = 500, bool $runPostSteps = true)
    {
        if (!$this->setting) {
            return ['success' => false, 'message' => 'Odoo settings not configured.'];
        }

        try {
            // 1. Authenticate with Odoo
            $authData = $this->odooCall('common', 'authenticate', [$this->db, $this->user, $this->apiKey, (object)[]]);
            
            if (!$authData['success'] || empty($authData['result'])) {
                $errorMsg = $authData['error'] ?? 'Authentication failed';
                $this->logHistory($sourceType, 'Failed', 0, "Auth Error: " . $errorMsg);
                return ['success' => false, 'message' => "Odoo Auth Failed: $errorMsg"];
            }

            $this->uid = $authData['result'];
            // Never require mutating odoo_settings.last_sync = null for full syncs:
            $lastSyncUTC = (!$isFullSync && $this->setting->last_sync)
                ? Carbon::parse($this->setting->last_sync)->setTimezone('UTC')->format('Y-m-d H:i:s')
                : null;

            $ros = [];
            $moves = [];
            $hasMore = false;
            $nextOffset = $offset;

            // 2. Fetch Repair Orders (Job Orders)
            if ($phase === 'all' || $phase === 'ro') {
                $roDomain = [];
                if ($targetJo) {
                    if (is_array($targetJo)) {
                        $roDomain[] = ['name', 'in', $targetJo];
                    } else {
                        $roDomain[] = ['name', '=', $targetJo];
                    }
                } elseif ($lastSyncUTC) {
                    $roDomain[] = ['write_date', '>=', $lastSyncUTC];
                } else {
                    $roDomain[] = ['create_date', '>=', '2025-11-30 00:00:00'];
                }

                $rosData = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'repair.order', 'search_read',
                    [$roDomain],
                    [
                        'fields' => ['name', 'lot_id', 'lot_vehicle_ref', 'service_type', 'km_pickup', 'km_return', 'compute_job_card_repair_notes', 'product_model_type_combined', 'partner_id', 'vendor_id', 'rental_id', 'order_line_ids', 'repair_service_ids', 'state', 'create_date', 'move_id', 'vendor_bill_ids', 'schedule_date', 'repair_end_datetime', 'is_internal_repair'],
                        'limit' => $limit,
                        'offset' => $offset,
                        'order' => 'create_date asc'
                    ]
                ]);
                if (!$rosData['success']) {
                    $err = $rosData['error'] ?? 'Failed to fetch repair orders from Odoo';
                    $this->logHistory($sourceType, 'Failed', 0, 'Odoo RO Error: ' . $err);
                    return ['success' => false, 'message' => 'Odoo RO Error: ' . $err];
                }
                $ros = $rosData['result'] ?? [];
                
                if (count($ros) === $limit) {
                    $hasMore = true;
                    $nextOffset = $offset + $limit;
                }
            }

            // 3. Fetch Linked Vendor Bills (only if RO phase is done or phase is 'move')
            if (($phase === 'all' && !$hasMore) || $phase === 'move') {
                $moveOffset = ($phase === 'move') ? $offset : 0;
                $billDomain = [['repair_id', '!=', false], ['state', '!=', 'cancel'], ['move_type', '=', 'in_invoice']];
                if ($targetJo) {
                    $targetJoNames = is_array($targetJo) ? $targetJo : [$targetJo];
                    $billDomain[] = ['repair_id.name', 'in', $targetJoNames];
                } elseif ($lastSyncUTC) {
                    $billDomain[] = ['write_date', '>=', $lastSyncUTC];
                } else {
                    $billDomain[] = ['create_date', '>=', '2025-11-30 00:00:00'];
                }

                $movesData = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'account.move', 'search_read',
                    [$billDomain],
                    [
                        'fields' => ['name', 'partner_id', 'invoice_date', 'ref', 'line_ids', 'state', 'repair_id', 'create_date', 'amount_tax', 'amount_untaxed'], 
                        'limit' => $limit,
                        'offset' => $moveOffset,
                        'order' => 'create_date asc'
                    ]
                ]);
                
                if (!$movesData['success']) {
                    $err = $movesData['error'] ?? 'Failed to fetch vendor bills from Odoo';
                    $this->logHistory($sourceType, 'Failed', 0, 'Odoo Bill Error: ' . $err);
                    return ['success' => false, 'message' => 'Odoo Bill Error: ' . $err];
                }
                $moves = $movesData['result'] ?? [];
                
                if (count($moves) === $limit) {
                    $hasMore = true;
                    $nextOffset = $moveOffset + $limit;
                    $phase = 'move';
                } else {
                    $hasMore = false;
                    $nextOffset = 0;
                }
            }
            
            if (empty($ros) && empty($moves)) {
                if ($runPostSteps && !$hasMore && $phase !== 'ro' && empty($targetJo)) {
                    $this->setting->update(['last_sync' => now()]);
                }
                return [
                    'success' => true, 
                    'message' => 'No more records.', 
                    'items' => 0, 
                    'hasMore' => false, 
                    'nextOffset' => 0,
                    'phase' => $phase
                ];
            }

            // Backfill pre-2025-11-30 repair orders that received a Vendor Bill >= 2025-11-30
            // (e.g. JO created Oct/Nov 2025, billed Dec 2025 or Jan 2026 like JO-JKT/2025/04145)
            // so Step B does not silently skip them when $htransaksi is missing.
            if (!empty($moves)) {
                $roIdsInBatch = [];
                $roJobsInBatch = [];
                foreach ($ros as $ro) {
                    if (!empty($ro['id'])) $roIdsInBatch[(int) $ro['id']] = true;
                    if (!empty($ro['name'])) $roJobsInBatch[(string) $ro['name']] = true;
                }

                $candidateJobByRoId = [];
                foreach ($moves as $move) {
                    $rId = is_array($move['repair_id'] ?? null) ? (int) $move['repair_id'][0] : 0;
                    $jobNo = is_array($move['repair_id'] ?? null) ? (string) ($move['repair_id'][1] ?? '') : '';
                    $billDt = !empty($move['invoice_date']) && is_string($move['invoice_date'])
                        ? substr($move['invoice_date'], 0, 10)
                        : (!empty($move['create_date']) && is_string($move['create_date']) ? substr($move['create_date'], 0, 10) : '');
                    if ($rId > 0 && $jobNo !== '' && $billDt >= '2025-11-30' && !isset($roIdsInBatch[$rId]) && !isset($roJobsInBatch[$jobNo])) {
                        $candidateJobByRoId[$rId] = $jobNo;
                    }
                }

                if (!empty($candidateJobByRoId)) {
                    $existingJobs = Htransaksi::whereIn('nomor_job', array_values($candidateJobByRoId))
                        ->pluck('nomor_job')
                        ->flip()
                        ->all();
                    $missingRoIds = [];
                    foreach ($candidateJobByRoId as $rId => $jobNo) {
                        if (!isset($existingJobs[$jobNo])) {
                            $missingRoIds[] = $rId;
                        }
                    }

                    if (!empty($missingRoIds)) {
                        foreach (array_chunk($missingRoIds, 200) as $idChunk) {
                            $backfillRes = $this->odooCall('object', 'execute_kw', [
                                $this->db, $this->uid, $this->apiKey,
                                'repair.order', 'read',
                                [$idChunk],
                                ['fields' => ['name', 'lot_id', 'lot_vehicle_ref', 'service_type', 'km_pickup', 'km_return', 'compute_job_card_repair_notes', 'product_model_type_combined', 'partner_id', 'vendor_id', 'rental_id', 'order_line_ids', 'repair_service_ids', 'state', 'create_date', 'move_id', 'vendor_bill_ids', 'schedule_date', 'repair_end_datetime', 'is_internal_repair']]
                            ]);
                            if ($backfillRes['success'] && !empty($backfillRes['result'])) {
                                foreach ($backfillRes['result'] as $bfRo) {
                                    $bfRo['_backfill_from_bill'] = true;
                                    $ros[] = $bfRo;
                                }
                            }
                        }
                    }
                }
            }

            // --- Pre-fetch Related Data in Batch ---
            $allLotIds = [];
            $allLineIds = []; // account.move.line
            $allRoLineIds = []; // repair.order.line
            $allRoServiceIds = []; // repair.service
            $allRoMoveIds = []; // account.move (Sales Invoices)
            $allVendorBillIds = []; // vendor bills from ROs
            
            foreach ($ros as $ro) {
                if (!empty($ro['lot_id'])) $allLotIds[] = is_array($ro['lot_id']) ? $ro['lot_id'][0] : $ro['lot_id'];
                if (!empty($ro['order_line_ids'])) $allRoLineIds = array_merge($allRoLineIds, $ro['order_line_ids']);
                if (!empty($ro['repair_service_ids'])) $allRoServiceIds = array_merge($allRoServiceIds, $ro['repair_service_ids']);
                if (!empty($ro['move_id'])) $allRoMoveIds[] = is_array($ro['move_id']) ? $ro['move_id'][0] : $ro['move_id'];
                if (!empty($ro['vendor_bill_ids'])) $allVendorBillIds = array_merge($allVendorBillIds, $ro['vendor_bill_ids']);
            }
            foreach ($moves as $move) {
                if (!empty($move['line_ids'])) $allLineIds = array_merge($allLineIds, $move['line_ids']);
            }

            $allLotIds = array_values(array_unique($allLotIds));
            $allLineIds = array_values(array_unique($allLineIds));
            $allRoLineIds = array_values(array_unique($allRoLineIds));
            $allRoServiceIds = array_values(array_unique($allRoServiceIds));
            $allVendorBillIds = array_values(array_unique($allVendorBillIds));

            // Fetch Lots (Vehicles)
            $lotsMap = [];
            if (!empty($allLotIds)) {
                $res = $this->odooCall('object', 'execute_kw', [$this->db, $this->uid, $this->apiKey, 'stock.lot', 'read', [$allLotIds], ['fields' => ['name', 'ref', 'color_id', 'purchase_date', 'receive_date', 'last_km', 'last_km_update_date', 'lokasi_pemakaian', 'vehicle_condition', 'warning_month_interval', 'user_name', 'user_contact', 'vehicle_year', 'engine_number', 'product_id']]]);
                if ($res['success']) foreach ($res['result'] as $l) $lotsMap[$l['id']] = $l;
            }

            // Fetch RO Lines
            $roLinesMap = [];
            if (!empty($allRoLineIds)) {
                $res = $this->odooCall('object', 'execute_kw', [$this->db, $this->uid, $this->apiKey, 'repair.order.line', 'read', [$allRoLineIds], ['fields' => ['name', 'quantity', 'price_unit', 'price_subtotal', 'product_template_id', 'stock_move_id']]]);
                if ($res['success']) foreach ($res['result'] as $rl) $roLinesMap[$rl['id']] = $rl;
            }

            // Fetch Stock Moves linked to RO Lines
            $stockMovesMap = [];
            $allStockMoveIds = [];
            foreach ($roLinesMap as $rl) {
                if (!empty($rl['stock_move_id']) && is_array($rl['stock_move_id'])) {
                    $allStockMoveIds[] = $rl['stock_move_id'][0];
                }
            }
            $allStockMoveIds = array_values(array_unique($allStockMoveIds));
            if (!empty($allStockMoveIds)) {
                $res = $this->odooCall('object', 'execute_kw', [$this->db, $this->uid, $this->apiKey, 'stock.move', 'read', [$allStockMoveIds], ['fields' => ['date']]]);
                if ($res['success']) foreach ($res['result'] as $sm) $stockMovesMap[$sm['id']] = $sm;
            }

            // Fetch Service Lines
            $roServicesMap = [];
            if (!empty($allRoServiceIds)) {
                $res = $this->odooCall('object', 'execute_kw', [$this->db, $this->uid, $this->apiKey, 'repair.service', 'read', [$allRoServiceIds], ['fields' => ['name', 'quantity', 'price_subtotal', 'product_id']]]);
                if (!$res['success']) \Log::error("REPAIR SERVICE ERROR: ".json_encode($res)); if ($res['success']) foreach ($res['result'] as $rs) $roServicesMap[$rs['id']] = $rs;
            }

            // Fetch Bill Lines
            $billLinesMap = [];
            if (!empty($allLineIds)) {
                $res = $this->odooCall('object', 'execute_kw', [$this->db, $this->uid, $this->apiKey, 'account.move.line', 'read', [$allLineIds], ['fields' => ['move_id', 'name', 'quantity', 'price_unit', 'price_subtotal', 'price_total', 'display_type', 'debit', 'credit', 'balance', 'product_id', 'account_id']]]);
                if ($res['success']) {
                    foreach ($res['result'] as $bl) {
                        $mId = is_array($bl['move_id']) ? $bl['move_id'][0] : $bl['move_id'];
                        $billLinesMap[$mId][] = $bl;
                    }
                }
            }
            
            // Fetch RO Linked Moves (Sales Invoices for Revenue Tax)
            $roMovesMap = [];
            if (!empty($allRoMoveIds)) {
                $res = $this->odooCall('object', 'execute_kw', [$this->db, $this->uid, $this->apiKey, 'account.move', 'read', [$allRoMoveIds], ['fields' => ['amount_tax']]]);
                if ($res['success']) foreach ($res['result'] as $rm) $roMovesMap[$rm['id']] = $rm;
            }

            // Fetch Vendor Bills linked to ROs (for tax & untaxed amounts)
            // Map: repair_order_id => aggregated bill data (filters out duplicated manual stock bills via `ref`
            // and excludes Account 118005 "By Yang Ditagihkan Kembali" lines)
            $reimbAccIds = (!empty($allVendorBillIds) || !empty($moves)) ? $this->getReimbursableAccountIds() : [];
            $reimbByVendorBillId = [];
            if (!empty($reimbAccIds) && !empty($allVendorBillIds)) {
                foreach (array_chunk($allVendorBillIds, 500) as $vbChunk) {
                    $rlRes = $this->odooCall('object', 'execute_kw', [
                        $this->db, $this->uid, $this->apiKey,
                        'account.move.line', 'search_read',
                        [[['move_id', 'in', $vbChunk], ['account_id', 'in', $reimbAccIds]]],
                        ['fields' => ['id', 'move_id', 'display_type', 'price_subtotal', 'price_total', 'account_id']],
                    ]);
                    if (($rlRes['success'] ?? false) && is_array($rlRes['result'] ?? null)) {
                        foreach ($rlRes['result'] as $rl) {
                            $dt = (string) ($rl['display_type'] ?? '');
                            if (in_array($dt, ['line_section', 'line_note', 'payment_term', 'tax'], true)) {
                                continue;
                            }
                            $mId = is_array($rl['move_id'] ?? null) ? (int) ($rl['move_id'][0] ?? 0) : (int) ($rl['move_id'] ?? 0);
                            if ($mId <= 0) {
                                continue;
                            }
                            $sub = (float) ($rl['price_subtotal'] ?? 0);
                            $tot = (float) ($rl['price_total'] ?? $sub);
                            if (!isset($reimbByVendorBillId[$mId])) {
                                $reimbByVendorBillId[$mId] = ['untaxed' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'line_count' => 0];
                            }
                            $reimbByVendorBillId[$mId]['untaxed'] += $sub;
                            $reimbByVendorBillId[$mId]['tax'] += ($tot - $sub);
                            $reimbByVendorBillId[$mId]['total'] += $tot;
                            $reimbByVendorBillId[$mId]['line_count']++;
                        }
                    }
                }
            }
            $vendorBillsByRo = [];
            if (!empty($allVendorBillIds)) {
                $roNameById = [];
                foreach ($ros as $roItem) {
                    if (!empty($roItem['id']) && !empty($roItem['name'])) {
                        $roNameById[(int) $roItem['id']] = trim((string) $roItem['name']);
                    }
                }
                $res = $this->odooCall('object', 'execute_kw', [$this->db, $this->uid, $this->apiKey, 'account.move', 'read', [$allVendorBillIds], ['fields' => ['id', 'name', 'ref', 'move_type', 'repair_id', 'invoice_date', 'amount_tax', 'amount_untaxed', 'amount_total', 'state']]]);
                if ($res['success']) {
                    $rawBillsByRo = [];
                    foreach ($res['result'] as $bill) {
                        $roId = is_array($bill['repair_id'] ?? null) ? (int) ($bill['repair_id'][0] ?? 0) : (int) ($bill['repair_id'] ?? 0);
                        if ($roId > 0) {
                            $rawBillsByRo[$roId][] = $bill;
                        }
                    }
                    foreach ($rawBillsByRo as $roId => $roBills) {
                        $posted = [];
                        $draft = [];
                        $cancel = [];
                        foreach ($roBills as $b) {
                            $mType = (string) ($b['move_type'] ?? 'in_invoice');
                            if ($mType !== '' && !in_array($mType, ['in_invoice', 'in_refund'], true)) {
                                continue;
                            }
                            $st = (string) ($b['state'] ?? '');
                            $hasAmt = abs((float) ($b['amount_untaxed'] ?? 0)) > 0.0 || abs((float) ($b['amount_total'] ?? 0)) > 0.0;
                            if ($st === 'posted') {
                                $posted[] = $b;
                            } elseif ($st === 'draft' && $hasAmt) {
                                $draft[] = $b;
                            } elseif ($st === 'cancel' && $hasAmt) {
                                $cancel[] = $b;
                            }
                        }
                        $selected = !empty($posted) ? $posted : (!empty($draft) ? $draft : $cancel);
                        if (empty($selected)) {
                            continue;
                        }
                        $roName = $roNameById[$roId] ?? (is_array($selected[0]['repair_id'] ?? null) ? trim((string) ($selected[0]['repair_id'][1] ?? '')) : '');
                        if (count($selected) > 1 && $roName !== '') {
                            $refMatched = array_values(array_filter(
                                $selected,
                                static fn (array $b): bool => stripos((string) ($b['ref'] ?? ''), $roName) !== false
                            ));
                            if (!empty($refMatched)) {
                                $selected = $refMatched;
                            }
                        }
                        $sumUntaxed = 0.0;
                        $sumTax = 0.0;
                        $sumTotal = 0.0;
                        $firstDate = null;
                        $hadReimb = false;
                        foreach ($selected as $b) {
                            $sign = ((string) ($b['move_type'] ?? 'in_invoice')) === 'in_refund' ? -1.0 : 1.0;
                            $bId = (int) ($b['id'] ?? 0);
                            $reimb = $reimbByVendorBillId[$bId] ?? null;
                            $reimbUntaxed = $reimb ? (float) $reimb['untaxed'] : 0.0;
                            $reimbTax = $reimb ? (float) $reimb['tax'] : 0.0;
                            $reimbTotal = $reimb ? (float) $reimb['total'] : 0.0;
                            if ($reimb !== null && ($reimb['line_count'] ?? 0) > 0) {
                                $hadReimb = true;
                            }
                            $sumUntaxed += $sign * ((float) ($b['amount_untaxed'] ?? 0) - $reimbUntaxed);
                            $sumTax += $sign * ((float) ($b['amount_tax'] ?? 0) - $reimbTax);
                            $sumTotal += $sign * ((float) ($b['amount_total'] ?? 0) - $reimbTotal);
                            $dt = !empty($b['invoice_date']) && is_string($b['invoice_date']) ? $b['invoice_date'] : null;
                            if ($dt !== null && ($firstDate === null || $dt < $firstDate)) {
                                $firstDate = $dt;
                            }
                        }
                        $vendorBillsByRo[$roId] = [
                            'repair_id' => $selected[0]['repair_id'] ?? $roId,
                            'invoice_date' => $firstDate,
                            'amount_tax' => $sumTax,
                            'amount_untaxed' => $sumUntaxed,
                            'amount_total' => $sumTotal,
                            'state' => $selected[0]['state'] ?? 'posted',
                            'has_reimbursable_lines' => $hadReimb,
                            'is_fully_reimbursed' => $hadReimb && abs($sumUntaxed) < 0.01 && abs($sumTotal) < 0.01,
                        ];
                    }
                }
            }
            // Pre-compute Ori vs GS unit_status for repair orders
            $unitStatusMap = !empty($ros) ? $this->resolveUnitStatusMap($ros) : [];
            // --- End Batch Pre-fetch ---

            DB::beginTransaction();
            $itemsSynced = 0;

            // Step A: Process Job Orders (Repair Orders)
            foreach ($ros as $ro) {
                try {
                $jobNo = $ro['name'];
                $chassisNo = $ro['lot_vehicle_ref'];
                $orderLotId = is_array($ro['lot_id']) ? $ro['lot_id'][0] : null;
                $plateNo = is_array($ro['lot_id']) ? $ro['lot_id'][1] : null;

                $purchaseDate = null;
                $receiveDate = null;
                $lastKm = null;
                $lastKmUpdateDate = null;
                $vehicleYear = null;
                $engineNumber = null;
                $warna = '';
                $lokasiPemakaian = null;
                $lokasiUnit = null;
                $intervalServiceMonths = null;
                $userName = null;
                $userContact = null;
                $lot = null;

                if ($orderLotId && isset($lotsMap[$orderLotId])) {
                    $lot = $lotsMap[$orderLotId];
                    if (!$chassisNo) $chassisNo = $lot['name'];
                    if (!$plateNo || preg_match('/^\d+$/', $plateNo)) $plateNo = $lot['ref'];
                    if (!empty($lot['purchase_date']) && is_string($lot['purchase_date'])) $purchaseDate = $lot['purchase_date'];
                    if (!empty($lot['receive_date']) && is_string($lot['receive_date'])) $receiveDate = $lot['receive_date'];
                    if (isset($lot['last_km']) && $lot['last_km'] !== false && is_numeric($lot['last_km'])) $lastKm = (int) $lot['last_km'];
                    if (!empty($lot['last_km_update_date']) && is_string($lot['last_km_update_date'])) $lastKmUpdateDate = $lot['last_km_update_date'];
                    if (!empty($lot['lokasi_pemakaian']) && is_string($lot['lokasi_pemakaian'])) $lokasiPemakaian = mb_substr(trim($lot['lokasi_pemakaian']), 0, 255, 'UTF-8');
                    if (!empty($lot['vehicle_condition']) && is_string($lot['vehicle_condition'])) $lokasiUnit = mb_substr(trim($lot['vehicle_condition']), 0, 150, 'UTF-8');
                    if (isset($lot['warning_month_interval']) && is_numeric($lot['warning_month_interval']) && (int) $lot['warning_month_interval'] > 0) $intervalServiceMonths = (int) $lot['warning_month_interval'];
                    if (!empty($lot['user_name']) && is_string($lot['user_name'])) $userName = mb_substr(trim($lot['user_name']), 0, 150, 'UTF-8');
                    if (!empty($lot['user_contact']) && is_string($lot['user_contact'])) $userContact = mb_substr(trim($lot['user_contact']), 0, 100, 'UTF-8');
                    if (!empty($lot['vehicle_year'])) $vehicleYear = $lot['vehicle_year'];
                    if (!empty($lot['engine_number'])) $engineNumber = $lot['engine_number'];
                    if (!empty($lot['color_id']) && is_array($lot['color_id'])) $warna = $lot['color_id'][1];
                }

                // Use create_date for the date filter instead of schedule_date, because
                // schedule_date can be backdated (e.g. a JO created in Jan 2026 may have
                // schedule_date in Nov 2025), which would incorrectly skip legitimate orders.
                // Exception: allow pre-2025-11-30 JOs that received a Vendor Bill >= 2025-11-30
                // (or were explicitly targeted via $targetJo / bill backfill).
                $jobDate = $ro['create_date'] ? Carbon::parse($ro['create_date'])->format('Y-m-d') : null;
                $linkedBillDate = isset($vendorBillsByRo[$ro['id']]['invoice_date']) && is_string($vendorBillsByRo[$ro['id']]['invoice_date'])
                    ? substr($vendorBillsByRo[$ro['id']]['invoice_date'], 0, 10)
                    : null;
                $allowPreCutoff = !empty($ro['_backfill_from_bill'])
                    || !empty($targetJo)
                    || ($linkedBillDate !== null && $linkedBillDate >= '2025-11-30');
                if ($jobDate && $jobDate < '2025-11-30' && !$allowPreCutoff) {
                    Log::info('Skipping JO due to create_date < 2025-11-30: ' . ($ro['name'] ?? 'unknown') . ' (' . $jobDate . ')');
                    continue;
                }

                if (!$chassisNo) continue;

                // Sync Vehicle
                $mobil = Mobil::where('nomor_chassis', $chassisNo)->first();

                // Extract vehicle model from product_id if available (Odoo stock.lot -> product.product)
                // product_id is a many2one [id, display_name] e.g. [9025, "[TYT-ALPG25-AT-B] TOYOTA ALPHARD 2.5 G A/T BENSIN"]
                $vehicleModel = '';
                if (!empty($lot['product_id']) && is_array($lot['product_id'])) {
                    $vehicleModel = mb_substr($lot['product_id'][1], 0, 100, 'UTF-8');
                }

                if ($mobil) {
                    $updateData = ['nomor_polisi' => $plateNo ?: $mobil->nomor_polisi];
                    
                    // Update vehicle details if we got them from Odoo
                    if ($purchaseDate) {
                        $updateData['tanggal_pembelian'] = $purchaseDate;
                    }
                    if ($receiveDate) {
                        $updateData['tanggal_penyerahan'] = $receiveDate;
                    }
                    if ($lastKm !== null) {
                        $updateData['last_km'] = $lastKm;
                    }
                    if ($lastKmUpdateDate) {
                        $updateData['last_km_update_date'] = $lastKmUpdateDate;
                    }
                    if ($lokasiPemakaian !== null && $lokasiPemakaian !== '') {
                        $updateData['lokasi_pemakaian'] = $lokasiPemakaian;
                    }
                    if ($lokasiUnit !== null && $lokasiUnit !== '') {
                        $updateData['lokasi_unit'] = $lokasiUnit;
                    }
                    if ($intervalServiceMonths !== null) {
                        $updateData['interval_service_months'] = $intervalServiceMonths;
                    }
                    if ($userName !== null && $userName !== '') {
                        $updateData['user_name'] = $userName;
                    }
                    if ($userContact !== null && $userContact !== '') {
                        $updateData['user_contact'] = $userContact;
                    }
                    if ($vehicleYear) {
                        $updateData['tahun_pembuatan'] = $vehicleYear;
                    }
                    if ($engineNumber) {
                        $updateData['nomor_mesin'] = $engineNumber;
                    }
                    if ($warna) {
                        $updateData['warna'] = $warna;
                    }
                    if ($vehicleModel) {
                        $updateData['model'] = $vehicleModel;
                    }
                    
                    $mobil->update($updateData);
                } else {
                    $mobil = Mobil::create([
                        'nomor_chassis' => $chassisNo,
                        'nomor_polisi' => mb_substr($plateNo ?? '', 0, 25, 'UTF-8'),
                        'nopol' => mb_substr($plateNo ?? '', 0, 25, 'UTF-8'),
                        'warna' => $warna ?: '',
                        'tanggal_pembelian' => $purchaseDate ?: now()->format('Y-m-d'),
                        'tanggal_penyerahan' => $receiveDate,
                        'last_km' => $lastKm,
                        'last_km_update_date' => $lastKmUpdateDate,
                        'interval_service_months' => $intervalServiceMonths,
                        'user_name' => $userName,
                        'user_contact' => $userContact,
                        'lokasi_pemakaian' => $lokasiPemakaian,
                        'lokasi_unit' => $lokasiUnit,
                        'nomor_kk' => '',
                        'model' => $vehicleModel,
                        'tahun_pembuatan' => $vehicleYear ?: now()->format('Y'),
                        'nomor_mesin' => $engineNumber ?: '',
                        'kode_sup' => '',
                    ]);
                }

                // Sync Vendor/Supplier from repair.order's native vendor_id field.
                // This is the actual Vendor field in Odoo, distinct from partner_id (customer).
                $supplierId = '0';
                if (!empty($ro['vendor_id']) && is_array($ro['vendor_id'])) {
                    $supplierId = 'O-' . $ro['vendor_id'][0];
                    \App\Models\Supplier::updateOrCreate(
                        ['kode_supplier' => $supplierId],
                        ['nama_supplier' => mb_substr($ro['vendor_id'][1], 0, 100, 'UTF-8')]
                    );
                }

                // Sync Customer from repair.order's partner_id field.
                $customerId = 0;
                if (!empty($ro['partner_id']) && is_array($ro['partner_id'])) {
                    $partnerNameRaw = $ro['partner_id'][1];
                    $kodeCustomer = '';
                    $namaCustomer = trim($partnerNameRaw);

                    if (preg_match('/^\[(.*?)\]\s*(.*)$/', $partnerNameRaw, $matches)) {
                        $kodeCustomer = trim($matches[1]);
                        $namaCustomer = trim($matches[2]);
                    }

                    $customer = null;
                    if ($kodeCustomer) {
                        $customer = \App\Models\Customer::where('kode_customer', $kodeCustomer)->first();
                    }
                    if (!$customer && $namaCustomer) {
                        $customer = \App\Models\Customer::where('nama_customer', $namaCustomer)->first();
                    }

                    if (!$customer) {
                        $customer = \App\Models\Customer::create([
                            'kode_customer' => $kodeCustomer ?: 'O-' . $ro['partner_id'][0],
                            'nama_customer' => mb_substr($namaCustomer, 0, 100, 'UTF-8')
                        ]);
                    }
                    $customerId = $customer->id;
                }

                // Sync Head
                $headerData = [
                    'nomor_job' => $jobNo,
                    'nomor_invoice' => $jobNo, // Default to jobNo if no bill yet
                    'tanggal_job' => $ro['schedule_date'] ? Carbon::parse($ro['schedule_date'])->format('Y-m-d') : null,
                    'tanggal_invoice' => $ro['schedule_date'] ? Carbon::parse($ro['schedule_date'])->format('Y-m-d') : null,
                    'tanggal_close' => $ro['repair_end_datetime'] ? Carbon::parse($ro['repair_end_datetime'])->format('Y-m-d') : null,
                    'nomor_chassis' => mb_substr($chassisNo, 0, 50, 'UTF-8'),
                    'posisi_km' => $ro['km_return'] ?: ($ro['km_pickup'] ?? 0),
                    'mtrs' => $ro['km_return'] ?: ($ro['km_pickup'] ?? 0),
                    'keterangan' => $this->formatRepairNotes($ro['compute_job_card_repair_notes'] ?? ''),
                    'nomor_sv' => mb_substr($ro['service_type'] ?? '', 0, 50, 'UTF-8'),
                    'id_customer' => $customerId,
                    'unit_status' => $unitStatusMap[$jobNo] ?? null,
                    'sup_invoice' => 0,
                    'pajak' => '0',
                    'kode_sup' => $supplierId,
                    'kode_servis' => 0,
                    'nomor_req' => '',
                    'harga_part' => 0,
                    'harga_oli' => 0,
                    'harga_lbr' => 0,
                    'harga_oth' => 0,
                    'harga_total' => 0,
                    'harga_pajak' => 0,
                    'harga_jual' => 0,
                    'harga_pajak_jual' => 0,
                    'state' => $ro['state'] ?? null,
                    'is_internal' => !empty($ro['is_internal_repair']) ? 1 : 0,
                ];

                $htransaksi = Htransaksi::updateOrCreate(['nomor_job' => $jobNo], $headerData);

                // Override state to cancel if:
                // 1. Vendor is OTHERS (O-10404) - workaround for cancelled jobs, OR
                // 2. Repair notes contain cancellation keywords (batal, cancel, etc.)
                $repairNotes = strip_tags($ro['compute_job_card_repair_notes'] ?? '');
                $hasCancelKeyword = preg_match('/\b(batal|cancel|dibatalkan|cancelled|void|pembatalan)\b/i', $repairNotes);
                if ($supplierId === 'O-10404' || $hasCancelKeyword) {
                    $htransaksi->update(['state' => 'cancel']);
                }

                // Sync Detail Lines (Draft from JO)
                Dtransaksi::where('nomor_invoice', $htransaksi->nomor_invoice)->delete();
                $totalJO = 0;
                $insertedLineNames = [];
                
                // Process Services (repair_service_ids) first as they have accurate tax subtotals
                $roServices = is_array($ro['repair_service_ids']) ? $ro['repair_service_ids'] : [];
                foreach ($roServices as $lid) {
                    $ld = $roServicesMap[$lid] ?? null;
                    if (!$ld) {
                        continue;
                    }

                    $qty = $ld['quantity'] ?? 1;
                    $subtotal = $ld['price_subtotal'];
                    $price_unit = $qty > 0 ? ($subtotal / $qty) : $subtotal;

                    $cleanName = mb_substr($this->sanitizeText($ld['name']), 0, 255, 'UTF-8');
                    $insertedLineNames[] = $cleanName;

                    $totalJO += $subtotal;
                    Dtransaksi::create([
                        'nomor_invoice' => $htransaksi->nomor_invoice,
                        'deskripsi' => $cleanName,
                        'tanggal_part_keluar' => null,
                        'jumlah' => $qty,
                        'harga' => $price_unit,
                        'value' => $subtotal,
                        'discount' => 0,
                        'mnt_grp' => '',
                        'product' => is_array($ld['product_id'] ?? null) ? ($ld['product_id'][1] ?? '') : '',
                        'lbr_grp' => '',
                        'note' => ''
                    ]);
                }

                // Process Parts (order_line_ids) from roLinesMap
                $roLines = is_array($ro['order_line_ids']) ? $ro['order_line_ids'] : [];
                foreach ($roLines as $lid) {
                    $ld = $roLinesMap[$lid] ?? null;
                    if (!$ld) continue;

                    $cleanName = mb_substr($this->sanitizeText($ld['name']), 0, 255, 'UTF-8');
                    if (!empty($ro['is_internal_repair']) && !empty($ld['product_template_id']) && is_array($ld['product_template_id'])) {
                        $templateName = $ld['product_template_id'][1] ?? '';
                        if (preg_match('/^(\[[^\]]+\])/', $templateName, $matches)) {
                            $partCode = $matches[1];
                            if (strpos($cleanName, $partCode) !== 0) {
                                $cleanName = mb_substr($partCode . ' ' . $cleanName, 0, 255, 'UTF-8');
                            }
                        }
                    }
                    if (in_array($cleanName, $insertedLineNames)) continue;

                    $subtotal = $ld['price_subtotal'];
                    if ($subtotal == 0 && isset($ld['price_unit']) && $ld['price_unit'] > 0) {
                        $subtotal = $ld['price_unit'] * $ld['quantity'];
                    }

                    $tanggalKeluar = null;
                    if (!empty($ld['stock_move_id']) && is_array($ld['stock_move_id'])) {
                        $smId = $ld['stock_move_id'][0];
                        if (isset($stockMovesMap[$smId]) && !empty($stockMovesMap[$smId]['date'])) {
                            $tanggalKeluar = \Carbon\Carbon::parse($stockMovesMap[$smId]['date'], 'UTC')
                                ->setTimezone('Asia/Jakarta')
                                ->format('Y-m-d H:i:s');
                        }
                    }

                    $totalJO += $subtotal;
                    Dtransaksi::create([
                        'nomor_invoice' => $htransaksi->nomor_invoice,
                        'deskripsi' => $cleanName,
                        'tanggal_part_keluar' => $tanggalKeluar,
                        'jumlah' => $ld['quantity'],
                        'harga' => $ld['price_unit'],
                        'value' => $subtotal,
                        'discount' => 0,
                        'mnt_grp' => '',
                        'product' => is_array($ld['product_template_id'] ?? null) ? ($ld['product_template_id'][1] ?? '') : '',
                        'lbr_grp' => '',
                        'note' => ''
                    ]);
                }
                $roMoveId = is_array($ro['move_id']) ? $ro['move_id'][0] : $ro['move_id'];
                $roId = $ro['id'];
                $roTax = 0;
                $roHargaPart = $totalJO;
                $roHargaTotal = $totalJO;
                
                // Prefer vendor bill (most accurate, includes tax)
                // harga_total stores the UNTAXED amount; harga_pajak stores tax separately
                // so that grandTotal (harga_total + harga_pajak) = full total without double-counting
                if (isset($vendorBillsByRo[$roId])) {
                    if (!empty($vendorBillsByRo[$roId]['is_fully_reimbursed'])) {
                        if ($htransaksi->nomor_invoice !== '' && $htransaksi->nomor_invoice !== '/') {
                            Dtransaksi::where('nomor_invoice', $htransaksi->nomor_invoice)->delete();
                        }
                        $reimbUpdate = [
                            'harga_part' => 0,
                            'harga_total' => 0,
                            'harga_jual' => 0,
                            'harga_pajak' => 0,
                            'harga_pajak_jual' => 0,
                        ];
                        if ($htransaksi->state !== 'cancel') {
                            $reimbUpdate['state'] = 'reimbursed';
                        }
                        $htransaksi->update($reimbUpdate);
                        $itemsSynced++;
                        continue;
                    }
                    $roTax = $vendorBillsByRo[$roId]['amount_tax'];
                    $roHargaPart = !empty($vendorBillsByRo[$roId]['has_reimbursable_lines'])
                        ? $vendorBillsByRo[$roId]['amount_untaxed']
                        : ($vendorBillsByRo[$roId]['amount_untaxed'] ?: $totalJO);
                    $roHargaTotal = $roHargaPart; // untaxed only; tax is in harga_pajak
                } elseif ($roMoveId && isset($roMovesMap[$roMoveId])) {
                    $roTax = $roMovesMap[$roMoveId]['amount_tax'];
                    // roHargaTotal stays as $totalJO (already untaxed from JO lines)
                }

                $htransaksi->update([
                    'harga_part' => $roHargaPart,
                    'harga_total' => $roHargaTotal,
                    'harga_jual' => $roHargaTotal,
                    'harga_pajak' => $roTax,
                    'harga_pajak_jual' => $roTax,
                ]);
                $itemsSynced++;
                } catch (\Exception $roEx) {
                    Log::warning('Skipping RO due to error: ' . ($ro['name'] ?? 'unknown') . ' - ' . $roEx->getMessage());
                }
            }

            // Step B: Overwrite with Bills (More accurate financials)
            // Guard against duplicated manual stock bills (e.g. Accounting clicked Duplicate on a JO bill,
            // copying repair_id onto a non-JO bill whose `ref` is blank or "STOCK ... (MANUAL)").
            $roHasRefMatchedBill = [];
            $nonRefRoIdsToCheck = [];
            foreach ($moves as $m) {
                $mRoId = is_array($m['repair_id'] ?? null) ? (int) ($m['repair_id'][0] ?? 0) : 0;
                $mJobNo = is_array($m['repair_id'] ?? null) ? trim((string) ($m['repair_id'][1] ?? '')) : '';
                if ($mRoId <= 0 || $mJobNo === '') {
                    continue;
                }
                if (stripos((string) ($m['ref'] ?? ''), $mJobNo) !== false) {
                    $roHasRefMatchedBill[$mRoId] = true;
                } else {
                    $nonRefRoIdsToCheck[$mRoId] = $mJobNo;
                }
            }
            $pendingCheckRoIds = array_values(array_diff(array_keys($nonRefRoIdsToCheck), array_keys($roHasRefMatchedBill)));
            if (!empty($pendingCheckRoIds)) {
                $sibRes = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'account.move', 'search_read',
                    [[['repair_id', 'in', $pendingCheckRoIds], ['state', '!=', 'cancel'], ['move_type', '=', 'in_invoice']]],
                    ['fields' => ['id', 'ref', 'repair_id']],
                ]);
                if (($sibRes['success'] ?? false) && is_array($sibRes['result'] ?? null)) {
                    foreach ($sibRes['result'] as $sb) {
                        $sRoId = is_array($sb['repair_id'] ?? null) ? (int) ($sb['repair_id'][0] ?? 0) : 0;
                        $sJobNo = $nonRefRoIdsToCheck[$sRoId] ?? (is_array($sb['repair_id'] ?? null) ? trim((string) ($sb['repair_id'][1] ?? '')) : '');
                        if ($sRoId > 0 && $sJobNo !== '' && stripos((string) ($sb['ref'] ?? ''), $sJobNo) !== false) {
                            $roHasRefMatchedBill[$sRoId] = true;
                        }
                    }
                }
            }

            // Group valid moves by jobNo so legitimate multi-bill JOs sum cleanly without overwriting
            $movesByJob = [];
            foreach ($moves as $move) {
                $rId = is_array($move['repair_id'] ?? null) ? (int) ($move['repair_id'][0] ?? 0) : 0;
                $jobNo = is_array($move['repair_id'] ?? null) ? trim((string) ($move['repair_id'][1] ?? '')) : '';
                if ($jobNo === '') {
                    continue;
                }
                if ($rId > 0 && !empty($roHasRefMatchedBill[$rId]) && stripos((string) ($move['ref'] ?? ''), $jobNo) === false) {
                    continue;
                }
                $movesByJob[$jobNo][] = $move;
            }

            foreach ($movesByJob as $jobNo => $jobMoves) {
                $htransaksi = Htransaksi::where('nomor_job', $jobNo)->first();
                if (!$htransaksi) continue;

                // Pick primary bill (prefer posted with real bill number)
                $primaryMove = $jobMoves[0];
                foreach ($jobMoves as $jm) {
                    $jmName = trim((string) ($jm['name'] ?? ''));
                    if (($jm['state'] ?? '') === 'posted' && $jmName !== '' && $jmName !== '/') {
                        $primaryMove = $jm;
                        break;
                    }
                }

                $rawInvoiceNo = trim((string) ($primaryMove['name'] ?? ''));
                $hasRealBillNumber = $rawInvoiceNo !== '' && $rawInvoiceNo !== '/';
                $existingInvoiceNo = trim((string) ($htransaksi->nomor_invoice ?? ''));
                if ($hasRealBillNumber) {
                    $invoiceNo = $rawInvoiceNo;
                } elseif ($existingInvoiceNo !== '' && $existingInvoiceNo !== '/') {
                    $invoiceNo = $existingInvoiceNo;
                } else {
                    $invoiceNo = (string) $jobNo;
                }

                $calculatedTotal = 0.0;
                $calculatedTax = 0.0;
                $earliestBillDate = null;
                $hadReimbLines = false;
                foreach ($jobMoves as $jm) {
                    $sign = ((string) ($jm['move_type'] ?? 'in_invoice')) === 'in_refund' ? -1.0 : 1.0;
                    $reimbUntaxed = 0.0;
                    $reimbTax = 0.0;
                    if (isset($billLinesMap[$jm['id']])) {
                        foreach ($billLinesMap[$jm['id']] as $bl) {
                            $dt = (string) ($bl['display_type'] ?? '');
                            if (in_array($dt, ['payment_term', 'tax', 'line_section', 'line_note'], true)) {
                                continue;
                            }
                            if ($this->isReimbursableBillLine($bl, $reimbAccIds)) {
                                $hadReimbLines = true;
                                $sub = (float) ($bl['price_subtotal'] ?? 0);
                                $tot = (float) ($bl['price_total'] ?? $sub);
                                $reimbUntaxed += $sub;
                                $reimbTax += ($tot - $sub);
                            }
                        }
                    }
                    $calculatedTotal += $sign * ((float) ($jm['amount_untaxed'] ?? 0) - $reimbUntaxed);
                    $calculatedTax += $sign * ((float) ($jm['amount_tax'] ?? 0) - $reimbTax);
                    $bDt = !empty($jm['invoice_date']) && is_string($jm['invoice_date']) ? $jm['invoice_date'] : null;
                    if ($bDt !== null && ($earliestBillDate === null || $bDt < $earliestBillDate)) {
                        $earliestBillDate = $bDt;
                    }
                }
                $isFullyReimbursed = $hadReimbLines && abs($calculatedTotal) < 0.01 && abs($calculatedTotal + $calculatedTax) < 0.01;

                // Sync Vendor/Supplier
                $supplierId = '0';
                if (!empty($primaryMove['partner_id']) && is_array($primaryMove['partner_id'])) {
                    $supplierId = 'O-' . $primaryMove['partner_id'][0];
                    \App\Models\Supplier::updateOrCreate(
                        ['kode_supplier' => $supplierId],
                        ['nama_supplier' => mb_substr($primaryMove['partner_id'][1], 0, 100, 'UTF-8')]
                    );
                }

                // Delete existing lines for both the old invoice number (job number) and the new bill number
                // Guard against empty or draft placeholder '/' so other draft jobs' lines are never wiped
                $deleteKeys = array_values(array_unique(array_filter(
                    [$existingInvoiceNo, $invoiceNo],
                    fn ($v) => is_string($v) && $v !== '' && $v !== '/'
                )));
                if (!empty($deleteKeys)) {
                    Dtransaksi::whereIn('nomor_invoice', $deleteKeys)->delete();
                }

                if ($isFullyReimbursed) {
                    $reimbUpdate = [
                        'nomor_invoice' => $invoiceNo,
                        'kode_sup' => $supplierId,
                        'harga_part' => 0,
                        'harga_pajak' => 0,
                        'harga_total' => 0,
                        'harga_jual' => 0,
                        'harga_pajak_jual' => 0,
                        'tanggal_invoice' => $earliestBillDate ?: $htransaksi->tanggal_job,
                    ];
                    if ($htransaksi->state !== 'cancel') {
                        $reimbUpdate['state'] = 'reimbursed';
                    }
                    $htransaksi->update($reimbUpdate);
                    $itemsSynced++;
                    continue;
                }

                foreach ($jobMoves as $jm) {
                    if (isset($billLinesMap[$jm['id']])) {
                        foreach ($billLinesMap[$jm['id']] as $line) {
                            if (in_array($line['display_type'], ['payment_term', 'tax'])) continue;
                            if ($this->isReimbursableBillLine($line, $reimbAccIds)) continue;

                            $amt = $line['price_subtotal'];
                            $cleanName = mb_substr($this->sanitizeText($line['name']), 0, 255, 'UTF-8');
                            if ($htransaksi->is_internal && !empty($line['product_id']) && is_array($line['product_id'])) {
                                $productName = $line['product_id'][1] ?? '';
                                if (preg_match('/^(\[[^\]]+\])/', $productName, $matches)) {
                                    $partCode = $matches[1];
                                    if (strpos($cleanName, $partCode) !== 0) {
                                        $cleanName = mb_substr($partCode . ' ' . $cleanName, 0, 255, 'UTF-8');
                                    }
                                }
                            }

                            Dtransaksi::create([
                                'nomor_invoice' => $invoiceNo,
                                'deskripsi' => $cleanName,
                                'tanggal_part_keluar' => null,
                                'jumlah' => $line['quantity'],
                                'harga' => $line['price_unit'] ?: ($line['quantity'] ? abs($amt/$line['quantity']) : 0),
                                'value' => $amt,
                                'discount' => 0,
                                'mnt_grp' => '',
                                'product' => is_array($line['product_id'] ?? null) ? ($line['product_id'][1] ?? '') : '',
                                'lbr_grp' => '',
                                'note' => $line['display_type'] ?? ''
                            ]);
                        }
                    }
                }

                $billUpdate = [
                    'nomor_invoice' => $invoiceNo,
                    'kode_sup' => $supplierId,
                    'harga_part' => $calculatedTotal,
                    'harga_pajak' => $calculatedTax,
                    'harga_total' => $calculatedTotal, // untaxed only; grandTotal = harga_total + harga_pajak
                    'tanggal_invoice' => $earliestBillDate ?: $htransaksi->tanggal_job
                ];
                if ($htransaksi->state === 'reimbursed') {
                    $billUpdate['state'] = (($primaryMove['state'] ?? '') === 'posted') ? 'close' : 'done';
                }
                $htransaksi->update($billUpdate);
                $itemsSynced++;
            }

            DB::commit();

            // Non-destructively flag Dec-2025 transition Rentcar duplicates that also exist as closed Odoo JOs
            if (!$hasMore && ($phase === 'move' || $phase === 'all') && empty($targetJo)) {
                $flagged = $this->markDec2025RentcarDuplicates();
                if ($flagged > 0) {
                    Log::info("Flagged {$flagged} transition-period Rentcar duplicate rows as state=duplicate_odoo.");
                }
            }
            
            // Only run heavy post-steps inline when caller requested monolithic mode ($runPostSteps = true)
            if ($runPostSteps && !$hasMore && ($phase === 'move' || $phase === 'all') && empty($targetJo)) {
                $this->setting->update(['last_sync' => now()]);
                
                // Sync ALL vehicles (stock.lot) from Odoo to fix purchase_date for
                // vehicles without any repair orders. Run in batches until complete.
                $vehicleOffset = 0;
                $vehicleLimit = 500;
                $vehicleTotal = 0;
                do {
                    $vehicleResult = $this->syncVehicles($sourceType, $vehicleOffset, $vehicleLimit);
                    if ($vehicleResult['success']) {
                        $vehicleTotal += $vehicleResult['items'] ?? 0;
                        $vehicleHasMore = $vehicleResult['hasMore'] ?? false;
                        $vehicleOffset = $vehicleResult['nextOffset'] ?? ($vehicleOffset + $vehicleLimit);
                    } else {
                        Log::warning('Vehicle sync batch failed: ' . ($vehicleResult['message'] ?? 'Unknown error'));
                        break;
                    }
                } while ($vehicleHasMore);
                
                if ($vehicleTotal > 0) {
                    Log::info("Vehicle sync completed: {$vehicleTotal} vehicles processed.");
                }

                // Automatically sync latest rental start dates and KM for all vehicles
                $rentalResult = $this->syncRentalStarts($sourceType);
                if ($rentalResult['success']) {
                    Log::info("Rental start sync completed: " . ($rentalResult['updated_vehicles'] ?? 0) . " vehicles updated.");
                }
            }

            $this->logHistory($sourceType, 'Success', $itemsSynced, "Batch processed: $itemsSynced items.");
            return [
                'success' => true, 
                'message' => "Synced $itemsSynced items successfully.", 
                'items' => $itemsSynced,
                'hasMore' => $hasMore,
                'nextOffset' => $nextOffset,
                'phase' => $phase
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Odoo Sync Error: ' . $e->getMessage());
            $this->logHistory($sourceType, 'Failed', 0, 'Exception: ' . $e->getMessage() . " line " . $e->getLine());
            return ['success' => false, 'message' => "Error: " . $e->getMessage()];
        }
    }

    /**
     * Non-destructively mark legacy Rentcar rows (state IS NULL or '') from the late-2025
     * Rentcar->Odoo transition period as state = 'duplicate_odoo' when an identical closed
     * Odoo 2025 JO already exists for the same vehicle (same chassis, same amount ±Rp 50,
     * within ±21 days or matching KM within ±45 days).
     * Reversible and idempotent: zero rows are deleted.
     */
    public function markDec2025RentcarDuplicates(): int
    {
        $odoo2025 = DB::table('htransaksi')
            ->whereIn('state', ['done', '2binvoiced', 'close'])
            ->where(function ($q) {
                $q->where('nomor_job', 'like', 'JO-%/2025/%')
                  ->orWhere(function ($q2) {
                      $q2->where('nomor_job', 'like', 'JO-%')
                         ->where('tanggal_job', '<=', '2025-12-31');
                  });
            })
            ->get(['id', 'nomor_job', 'nomor_chassis', 'tanggal_job', 'tanggal_invoice', 'posisi_km', 'harga_total']);

        if ($odoo2025->isEmpty()) {
            return 0;
        }

        // Include already-flagged 'duplicate_odoo' rows so each Odoo JO stays paired 1:1
        // with its original Rentcar twin and re-running sync NEVER flags a 2nd legitimate row.
        $rentcarCandidates = DB::table('htransaksi')
            ->where(function ($q) {
                $q->whereNull('state')->orWhereIn('state', ['', 'duplicate_odoo']);
            })
            ->where('tanggal_job', '>=', '2025-10-01')
            ->orderBy('id')
            ->get(['id', 'nomor_job', 'nomor_chassis', 'tanggal_job', 'posisi_km', 'harga_total', 'state']);

        if ($rentcarCandidates->isEmpty()) {
            return 0;
        }

        $rcByChassis = [];
        foreach ($rentcarCandidates as $rc) {
            $ch = strtoupper(preg_replace('/\s+/', '', (string) $rc->nomor_chassis));
            if ($ch !== '') {
                $rcByChassis[$ch][] = $rc;
            }
        }

        $toFlagIds = [];
        $usedRcIds = [];
        foreach ($odoo2025 as $od) {
            $ch = strtoupper(preg_replace('/\s+/', '', (string) $od->nomor_chassis));
            if ($ch === '' || empty($rcByChassis[$ch])) {
                continue;
            }
            $odAmt = (float) $od->harga_total;
            $odJoTs = strtotime(substr((string) $od->tanggal_job, 0, 10));
            $odInvTs = !empty($od->tanggal_invoice) ? strtotime(substr((string) $od->tanggal_invoice, 0, 10)) : false;
            $odKm = (int) $od->posisi_km;

            foreach ($rcByChassis[$ch] as $rc) {
                if (isset($usedRcIds[$rc->id])) {
                    continue;
                }
                $rcAmt = (float) $rc->harga_total;
                $rcTs = strtotime(substr((string) $rc->tanggal_job, 0, 10));
                $dJo = ($odJoTs && $rcTs) ? abs($odJoTs - $rcTs) / 86400 : 999;
                $dInv = ($odInvTs && $rcTs) ? abs($odInvTs - $rcTs) / 86400 : 999;
                $dayDiff = min($dJo, $dInv);
                $rcKm = (int) $rc->posisi_km;

                if ($odAmt > 0) {
                    if (abs($odAmt - $rcAmt) > 50) {
                        continue;
                    }
                    $isMatch = ($dayDiff <= 21 || ($odKm > 0 && $odKm === $rcKm && $dayDiff <= 45));
                } else {
                    // Free-service Rp 0 / Rp 1 / Rp 2 transition twins (strict ±3 days on same vehicle)
                    if ($rcAmt > 2) {
                        continue;
                    }
                    $isMatch = ($dayDiff <= 3 || ($odKm > 0 && $odKm === $rcKm && $dayDiff <= 7));
                }

                if ($isMatch) {
                    $usedRcIds[$rc->id] = true;
                    if (($rc->state ?? null) !== 'duplicate_odoo') {
                        $toFlagIds[] = (int) $rc->id;
                    }
                    break;
                }
            }
        }

        if (empty($toFlagIds)) {
            return 0;
        }

        $updated = 0;
        foreach (array_chunk($toFlagIds, 200) as $chunk) {
            $updated += DB::table('htransaksi')
                ->whereIn('id', $chunk)
                ->update(['state' => 'duplicate_odoo']);
        }

        return $updated;
    }

    public function getSyncStats($targetJo = null, bool $isFullSync = false)
    {
        if (!$this->setting) return ['success' => false, 'message' => 'Odoo settings not configured.'];

        $authData = $this->odooCall('common', 'authenticate', [$this->db, $this->user, $this->apiKey, (object)[]]);
        if (!$authData['success'] || empty($authData['result'])) {
            return ['success' => false, 'message' => $authData['error'] ?? 'Odoo authentication failed.'];
        }
        $uid = $authData['result'];

        $lastSyncUTC = (!$isFullSync && $this->setting->last_sync)
            ? Carbon::parse($this->setting->last_sync)->setTimezone('UTC')->format('Y-m-d H:i:s')
            : null;

        $roDomain = [];
        if ($targetJo) {
            $roDomain[] = ['name', '=', $targetJo];
        } elseif ($lastSyncUTC) {
            $roDomain[] = ['write_date', '>=', $lastSyncUTC];
        } else {
            $roDomain[] = ['create_date', '>=', '2025-11-30 00:00:00'];
        }

        $billDomain = [['repair_id', '!=', false], ['state', '!=', 'cancel'], ['move_type', '=', 'in_invoice']];
        if ($lastSyncUTC) {
            $billDomain[] = ['write_date', '>=', $lastSyncUTC];
        } else {
            $billDomain[] = ['create_date', '>=', '2025-11-30 00:00:00'];
        }

        $roCount = $this->odooCall('object', 'execute_kw', [$this->db, $uid, $this->apiKey, 'repair.order', 'search_count', [$roDomain]]);
        $billCount = $this->odooCall('object', 'execute_kw', [$this->db, $uid, $this->apiKey, 'account.move', 'search_count', [$billDomain]]);
        if (!$roCount['success'] || !$billCount['success']) {
            return ['success' => false, 'message' => $roCount['error'] ?? $billCount['error'] ?? 'Failed to fetch sync counts from Odoo.'];
        }

        $vehicleCount = 0;
        if (!$targetJo && ($isFullSync || ($roCount['result'] ?? 0) > 0 || ($billCount['result'] ?? 0) > 0)) {
            $vehRes = $this->odooCall('object', 'execute_kw', [$this->db, $uid, $this->apiKey, 'stock.lot', 'search_count', [[['ref', '!=', false]]]]);
            $vehicleCount = (int) ($vehRes['result'] ?? 0);
        }

        $roTotal = (int) ($roCount['result'] ?? 0);
        $billTotal = (int) ($billCount['result'] ?? 0);

        return [
            'success' => true,
            'ro_count' => $roTotal,
            'bill_count' => $billTotal,
            'vehicle_count' => $vehicleCount,
            'total' => $roTotal + $billTotal + $vehicleCount,
            'sync_started_at' => now()->format('Y-m-d H:i:s'),
        ];
    }

    public function backfillIsInternal($startDate = '2025-11-30 00:00:00')
    {
        if (!$this->setting) {
            return ['success' => false, 'message' => 'Odoo settings not configured.'];
        }

        try {
            // 1. Authenticate with Odoo
            $authData = $this->odooCall('common', 'authenticate', [$this->db, $this->user, $this->apiKey, (object)[]]);
            
            if (!$authData['success'] || empty($authData['result'])) {
                $errorMsg = $authData['error'] ?? 'Authentication failed';
                return ['success' => false, 'message' => "Odoo Auth Failed: $errorMsg"];
            }

            $this->uid = $authData['result'];

            $offset = 0;
            $limit = 1000;
            $updatedCount = 0;

            do {
                $roDomain = [['create_date', '>=', $startDate]];
                
                $rosData = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'repair.order', 'search_read',
                    [$roDomain],
                    [
                        'fields' => ['name', 'is_internal_repair'],
                        'limit' => $limit,
                        'offset' => $offset,
                        'order' => 'create_date asc'
                    ]
                ]);

                $ros = $rosData['result'] ?? [];
                if (empty($ros)) {
                    break;
                }

                foreach ($ros as $ro) {
                    $jobNo = $ro['name'];
                    $isInternal = !empty($ro['is_internal_repair']) ? 1 : 0;

                    $affected = DB::table('htransaksi')
                        ->where('nomor_job', $jobNo)
                        ->update(['is_internal' => $isInternal]);

                    if ($affected > 0) {
                        $updatedCount++;
                    }
                }

                $offset += $limit;
            } while (count($ros) === $limit);

            return ['success' => true, 'message' => "Backfill completed. Updated $updatedCount records."];

        } catch (\Exception $e) {
            Log::error('Odoo Backfill Error: ' . $e->getMessage());
            return ['success' => false, 'message' => "Error: " . $e->getMessage()];
        }
    }

    public function syncVehicles($sourceType = 'Manual', $offset = 0, $limit = 500)
    {
        if (!$this->setting) {
            return ['success' => false, 'message' => 'Odoo settings not configured.'];
        }

        try {
            // 1. Authenticate with Odoo
            $authData = $this->odooCall('common', 'authenticate', [$this->db, $this->user, $this->apiKey, (object)[]]);
            
            if (!$authData['success'] || empty($authData['result'])) {
                $errorMsg = $authData['error'] ?? 'Authentication failed';
                $this->logHistory($sourceType, 'Failed', 0, "Auth Error: " . $errorMsg);
                return ['success' => false, 'message' => "Odoo Auth Failed: $errorMsg"];
            }

            $this->uid = $authData['result'];

            // 2. Fetch ALL stock.lot records with ref (chassis)
            $domain = [['ref', '!=', false]];
            
            $lotsData = $this->odooCall('object', 'execute_kw', [
                $this->db, $this->uid, $this->apiKey,
                'stock.lot', 'search_read',
                [$domain],
                [
                    'fields' => [
                        'name', 'ref', 'color_id', 'purchase_date', 'receive_date',
                        'last_km', 'last_km_update_date', 'lokasi_pemakaian', 'vehicle_condition',
                        'warning_month_interval', 'user_name', 'user_contact',
                        'is_vendor_rent', 'product_qty',
                        'vehicle_year', 'engine_number', 'product_id'
                    ],
                    'limit' => $limit,
                    'offset' => $offset,
                    'order' => 'id asc'
                ]
            ]);

            $lots = $lotsData['result'] ?? [];
            $hasMore = count($lots) === $limit;
            $nextOffset = $hasMore ? $offset + $limit : 0;

            if (empty($lots)) {
                return [
                    'success' => true,
                    'message' => 'No vehicle records found.',
                    'items' => 0,
                    'hasMore' => false,
                    'nextOffset' => 0
                ];
            }

            // Batch-fetch product service intervals (km_service_berkala & warning_month_interval)
            $productIds = [];
            foreach ($lots as $lot) {
                if (!empty($lot['product_id']) && is_array($lot['product_id']) && !empty($lot['product_id'][0])) {
                    $productIds[(int) $lot['product_id'][0]] = true;
                }
            }
            $productsMap = [];
            if (!empty($productIds)) {
                $prodRes = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'product.product', 'read',
                    [array_keys($productIds)],
                    ['fields' => ['id', 'km_service_berkala', 'warning_month_interval']]
                ]);
                if ($prodRes['success'] && !empty($prodRes['result'])) {
                    foreach ($prodRes['result'] as $prod) {
                        $productsMap[(int) $prod['id']] = $prod;
                    }
                }
            }

            $itemsSynced = 0;

            foreach ($lots as $lot) {
                try {
                    $chassisNo = $lot['ref'] ?? null;
                    $plateNo = $lot['name'] ?? '';
                    $purchaseDate = (!empty($lot['purchase_date']) && is_string($lot['purchase_date'])) ? $lot['purchase_date'] : null;
                    $receiveDate = (!empty($lot['receive_date']) && is_string($lot['receive_date'])) ? $lot['receive_date'] : null;
                    $lastKm = (isset($lot['last_km']) && $lot['last_km'] !== false && is_numeric($lot['last_km'])) ? (int) $lot['last_km'] : null;
                    $lastKmUpdateDate = (!empty($lot['last_km_update_date']) && is_string($lot['last_km_update_date'])) ? $lot['last_km_update_date'] : null;
                    $lokasiPemakaian = (!empty($lot['lokasi_pemakaian']) && is_string($lot['lokasi_pemakaian'])) ? mb_substr(trim($lot['lokasi_pemakaian']), 0, 255, 'UTF-8') : null;
                    $lokasiUnit = (!empty($lot['vehicle_condition']) && is_string($lot['vehicle_condition'])) ? mb_substr(trim($lot['vehicle_condition']), 0, 150, 'UTF-8') : null;
                    $userName = (!empty($lot['user_name']) && is_string($lot['user_name'])) ? mb_substr(trim($lot['user_name']), 0, 150, 'UTF-8') : null;
                    $userContact = (!empty($lot['user_contact']) && is_string($lot['user_contact'])) ? mb_substr(trim($lot['user_contact']), 0, 100, 'UTF-8') : null;
                    $isVendorRent = !empty($lot['is_vendor_rent']);
                    $productQty = isset($lot['product_qty']) && is_numeric($lot['product_qty']) ? (float) $lot['product_qty'] : 0.0;
                    $isActiveSdp = !$isVendorRent && $productQty > 0.0;
                    $vehicleYear = $lot['vehicle_year'] ?? null;
                    $engineNumber = $lot['engine_number'] ?? null;
                    $warna = '';

                    if (!empty($lot['color_id']) && is_array($lot['color_id'])) {
                        $warna = $lot['color_id'][1];
                    }

                    // Extract vehicle model & service intervals from product_id (many2one [id, display_name])
                    $vehicleModel = '';
                    $prodId = (!empty($lot['product_id']) && is_array($lot['product_id'])) ? (int) ($lot['product_id'][0] ?? 0) : 0;
                    if (!empty($lot['product_id']) && is_array($lot['product_id'])) {
                        $vehicleModel = mb_substr($lot['product_id'][1], 0, 100, 'UTF-8');
                    }
                    $prodInfo = $prodId > 0 ? ($productsMap[$prodId] ?? null) : null;
                    $intervalServiceKm = ($prodInfo && isset($prodInfo['km_service_berkala']) && is_numeric($prodInfo['km_service_berkala']) && (float) $prodInfo['km_service_berkala'] > 0)
                        ? (int) round((float) $prodInfo['km_service_berkala'])
                        : null;
                    $intervalServiceMonths = (isset($lot['warning_month_interval']) && is_numeric($lot['warning_month_interval']) && (int) $lot['warning_month_interval'] > 0)
                        ? (int) $lot['warning_month_interval']
                        : (($prodInfo && isset($prodInfo['warning_month_interval']) && is_numeric($prodInfo['warning_month_interval']) && (int) $prodInfo['warning_month_interval'] > 0)
                            ? (int) $prodInfo['warning_month_interval']
                            : null);

                    if (!$chassisNo) continue;
                    $chassisNo = trim((string) $chassisNo);

                    // Format nopol: "B -1382-HZK"
                    $nopol = '';
                    if ($plateNo) {
                        // Try to format plate number with dashes
                        if (preg_match('/^([A-Z]+)\s*(\d+)\s*([A-Z]+)$/', $plateNo, $m)) {
                            $nopol = $m[1] . ' -' . $m[2] . '-' . $m[3];
                        } else {
                            $nopol = $plateNo;
                        }
                    }

                    $existingMobil = Mobil::where('nomor_chassis', $chassisNo)->first()
                        ?? Mobil::whereRaw('TRIM(nomor_chassis) = ?', [$chassisNo])->first();
                    if ($existingMobil) {
                        $updateData = [
                            'nomor_polisi' => mb_substr($plateNo, 0, 25, 'UTF-8'),
                            'nopol' => mb_substr($nopol ?: $plateNo, 0, 25, 'UTF-8'),
                            'warna' => $warna ?: '',
                            'tahun_pembuatan' => $vehicleYear ?: ($existingMobil->tahun_pembuatan ?: now()->format('Y')),
                            'nomor_mesin' => $engineNumber ?: ($existingMobil->nomor_mesin ?: ''),
                        ];
                        // Only overwrite model if we have a value from Odoo
                        if ($vehicleModel) {
                            $updateData['model'] = $vehicleModel;
                        }
                        if ($purchaseDate) {
                            $updateData['tanggal_pembelian'] = $purchaseDate;
                        }
                        if ($receiveDate) {
                            $updateData['tanggal_penyerahan'] = $receiveDate;
                        }
                        if ($lastKm !== null) {
                            $updateData['last_km'] = $lastKm;
                        }
                        if ($lastKmUpdateDate) {
                            $updateData['last_km_update_date'] = $lastKmUpdateDate;
                        }
                        if ($intervalServiceKm !== null) {
                            $updateData['interval_service_km'] = $intervalServiceKm;
                        }
                        if ($intervalServiceMonths !== null) {
                            $updateData['interval_service_months'] = $intervalServiceMonths;
                        }
                        if ($userName !== null && $userName !== '') {
                            $updateData['user_name'] = $userName;
                        }
                        if ($userContact !== null && $userContact !== '') {
                            $updateData['user_contact'] = $userContact;
                        }
                        if ($lokasiPemakaian !== null && $lokasiPemakaian !== '') {
                            $updateData['lokasi_pemakaian'] = $lokasiPemakaian;
                        }
                        if ($lokasiUnit !== null && $lokasiUnit !== '') {
                            $updateData['lokasi_unit'] = $lokasiUnit;
                        }
                        $updateData['is_vendor_rent'] = $isVendorRent ? 1 : 0;
                        $updateData['is_active_sdp'] = $isActiveSdp ? 1 : 0;
                        $existingMobil->update($updateData);
                    } else {
                        Mobil::create([
                            'nomor_chassis' => $chassisNo,
                            'nomor_polisi' => mb_substr($plateNo, 0, 25, 'UTF-8'),
                            'nopol' => mb_substr($nopol ?: $plateNo, 0, 25, 'UTF-8'),
                            'warna' => $warna ?: '',
                            'tanggal_pembelian' => $purchaseDate ?: now()->format('Y-m-d'),
                            'tanggal_penyerahan' => $receiveDate,
                            'last_km' => $lastKm,
                            'last_km_update_date' => $lastKmUpdateDate,
                            'interval_service_km' => $intervalServiceKm,
                            'interval_service_months' => $intervalServiceMonths,
                            'user_name' => $userName,
                            'user_contact' => $userContact,
                            'lokasi_pemakaian' => $lokasiPemakaian,
                            'lokasi_unit' => $lokasiUnit,
                            'is_vendor_rent' => $isVendorRent ? 1 : 0,
                            'is_active_sdp' => $isActiveSdp ? 1 : 0,
                            'tahun_pembuatan' => $vehicleYear ?: now()->format('Y'),
                            'nomor_mesin' => $engineNumber ?: '',
                            'nomor_kk' => '',
                            'model' => $vehicleModel,
                            'kode_sup' => '',
                        ]);
                    }

                    $itemsSynced++;
                } catch (\Exception $lotEx) {
                    \Log::warning('SyncVehicles: Skipping lot ' . ($lot['id'] ?? 'unknown') . ' - ' . $lotEx->getMessage());
                }
            }

            $this->logHistory($sourceType, 'Success', $itemsSynced, "Vehicles batch processed: $itemsSynced items (offset: $offset).");
            return [
                'success' => true,
                'message' => "Synced $itemsSynced vehicles.",
                'items' => $itemsSynced,
                'hasMore' => $hasMore,
                'nextOffset' => $nextOffset
            ];

        } catch (\Exception $e) {
            \Log::error('Odoo SyncVehicles Error: ' . $e->getMessage());
            $this->logHistory($sourceType, 'Failed', 0, 'Exception: ' . $e->getMessage() . " line " . $e->getLine());
            return ['success' => false, 'message' => "Error: " . $e->getMessage()];
        }
    }

    private function odooCall($service, $method, $args)
    {
        try {
            $response = Http::timeout(60)->connectTimeout(15)->when(app()->environment('local'), function ($request) {
                return $request->withoutVerifying();
            })->post("{$this->url}/jsonrpc", [
                'jsonrpc' => '2.0',
                'method' => 'call',
                'params' => [
                    'service' => $service,
                    'method' => $method,
                    'args' => $args,
                ],
                'id' => uniqid(),
            ]);

            $json = $response->json();
            
            if (isset($json['error'])) {
                return ['success' => false, 'error' => $json['error']['data']['message'] ?? $json['error']['message']];
            }

            return ['success' => true, 'result' => $json['result'] ?? null];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Resolve 'Ori' vs 'GS' per repair.order via Rental SO reserved_lot_ids.
     *
     * Rule 1: If repair.order.rental_id exists and its SO has reserved_lot_ids,
     *         lot_id in reserved_lot_ids => 'Ori', otherwise => 'GS'.
     * Rule 2 (fallback when rental_id is empty / has no reserved lots):
     *         if lot_id is reserved on any non-cancelled SO of partner_id => 'Ori',
     *         else if partner_id has rental SOs in Odoo => 'GS', else null.
     */
    private function resolveUnitStatusMap(array $ros): array
    {
        $rentalIds = [];
        foreach ($ros as $ro) {
            if (!empty($ro['rental_id']) && is_array($ro['rental_id'])) {
                $rentalIds[] = $ro['rental_id'][0];
            }
        }

        $soMap = !empty($rentalIds) ? $this->odooBatchRead('sale.order', $rentalIds, ['id', 'order_line', 'state']) : [];
        $lineIds = [];
        foreach ($soMap as $so) {
            if (($so['state'] ?? '') === 'cancel') {
                continue;
            }
            foreach ($so['order_line'] ?? [] as $lid) {
                $lineIds[] = $lid;
            }
        }

        $lineMap = !empty($lineIds) ? $this->odooBatchRead('sale.order.line', $lineIds, ['id', 'reserved_lot_ids']) : [];
        $rentalReservedLots = [];
        foreach ($soMap as $soId => $so) {
            if (($so['state'] ?? '') === 'cancel') {
                continue;
            }
            $reserved = [];
            foreach ($so['order_line'] ?? [] as $lid) {
                foreach ($lineMap[$lid]['reserved_lot_ids'] ?? [] as $rLotId) {
                    $reserved[$rLotId] = true;
                }
            }
            if (!empty($reserved)) {
                $rentalReservedLots[$soId] = $reserved;
            }
        }

        // Identify ROs needing fallback lookup (partner_id + lot_id present, but no rental_id reserved lots)
        $fallbackLotIds = [];
        $fallbackPartnerIds = [];
        foreach ($ros as $ro) {
            $lotId = is_array($ro['lot_id'] ?? null) ? $ro['lot_id'][0] : null;
            $partnerId = is_array($ro['partner_id'] ?? null) ? $ro['partner_id'][0] : null;
            $rentalId = is_array($ro['rental_id'] ?? null) ? $ro['rental_id'][0] : null;
            if ($lotId && $partnerId && (!$rentalId || empty($rentalReservedLots[$rentalId]))) {
                $fallbackLotIds[] = $lotId;
                $fallbackPartnerIds[] = $partnerId;
            }
        }

        $lotPartnerReserved = [];
        $partnersWithRentalSos = [];
        $fallbackLotIds = array_values(array_unique($fallbackLotIds));
        $fallbackPartnerIds = array_values(array_unique($fallbackPartnerIds));

        if (!empty($fallbackLotIds)) {
            $fallbackOrderIds = [];
            $fallbackLines = [];
            foreach (array_chunk($fallbackLotIds, 500) as $lotChunk) {
                $res = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'sale.order.line', 'search_read',
                    [[['reserved_lot_ids', 'in', $lotChunk], ['order_id.state', '!=', 'cancel']]],
                    ['fields' => ['order_id', 'reserved_lot_ids']]
                ]);
                if ($res['success']) {
                    foreach ($res['result'] ?? [] as $ln) {
                        $fallbackLines[] = $ln;
                        if (!empty($ln['order_id'][0])) {
                            $fallbackOrderIds[] = $ln['order_id'][0];
                        }
                    }
                }
            }
            $fallbackOrderMap = !empty($fallbackOrderIds)
                ? $this->odooBatchRead('sale.order', $fallbackOrderIds, ['id', 'partner_id'])
                : [];

            foreach ($fallbackLines as $ln) {
                $oid = $ln['order_id'][0] ?? null;
                $pid = ($oid && !empty($fallbackOrderMap[$oid]['partner_id'][0])) ? $fallbackOrderMap[$oid]['partner_id'][0] : null;
                if ($pid) {
                    foreach ($ln['reserved_lot_ids'] ?? [] as $rLotId) {
                        $lotPartnerReserved[$rLotId][$pid] = true;
                    }
                }
            }

            foreach (array_chunk($fallbackPartnerIds, 500) as $pChunk) {
                $res = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'sale.order', 'search_read',
                    [[['partner_id', 'in', $pChunk], ['is_rental_order', '=', true], ['state', '!=', 'cancel']]],
                    ['fields' => ['partner_id']]
                ]);
                if ($res['success']) {
                    foreach ($res['result'] ?? [] as $so) {
                        if (!empty($so['partner_id'][0])) {
                            $partnersWithRentalSos[$so['partner_id'][0]] = true;
                        }
                    }
                }
            }
        }

        return $this->evaluateUnitStatusFromMaps($ros, $rentalReservedLots, $lotPartnerReserved, $partnersWithRentalSos);
    }

    /**
     * Evaluate Ori / GS status for each RO using pre-loaded SO maps.
     */
    private function evaluateUnitStatusFromMaps(array $ros, array $rentalReservedLots, array $lotPartnerReserved, array $partnersWithRentalSos): array
    {
        $statusMap = [];
        foreach ($ros as $ro) {
            $jobNo = $ro['name'] ?? null;
            $lotId = is_array($ro['lot_id'] ?? null) ? $ro['lot_id'][0] : null;
            $partnerId = is_array($ro['partner_id'] ?? null) ? $ro['partner_id'][0] : null;
            $rentalId = is_array($ro['rental_id'] ?? null) ? $ro['rental_id'][0] : null;

            if (!$jobNo || !$lotId || !$partnerId) {
                continue;
            }

            if ($rentalId && !empty($rentalReservedLots[$rentalId])) {
                $statusMap[$jobNo] = isset($rentalReservedLots[$rentalId][$lotId]) ? 'Ori' : 'GS';
            } elseif (isset($lotPartnerReserved[$lotId][$partnerId])) {
                $statusMap[$jobNo] = 'Ori';
            } elseif (isset($partnersWithRentalSos[$partnerId])) {
                $statusMap[$jobNo] = 'GS';
            }
        }
        return $statusMap;
    }

    /**
     * Backfill unit_status ('Ori' / 'GS') on existing Odoo-synced htransaksi rows.
     */
    public function backfillUnitStatus(): array
    {
        if (!$this->setting) {
            return ['success' => false, 'message' => 'Odoo settings not configured.'];
        }

        try {
            $authData = $this->odooCall('common', 'authenticate', [$this->db, $this->user, $this->apiKey, (object)[]]);
            if (!$authData['success'] || empty($authData['result'])) {
                $errorMsg = $authData['error'] ?? 'Authentication failed';
                return ['success' => false, 'message' => "Odoo Auth Failed: $errorMsg"];
            }
            $this->uid = $authData['result'];

            // 1. Pre-load all non-cancelled rental SOs & reserved lots once
            $rentalReservedLots = [];
            $lotPartnerReserved = [];
            $partnersWithRentalSos = [];
            $soLineIds = [];
            $soMeta = [];

            $offset = 0;
            $limit = 2000;
            do {
                $res = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'sale.order', 'search_read',
                    [[['state', '!=', 'cancel'], ['is_rental_order', '=', true]]],
                    ['fields' => ['id', 'partner_id', 'order_line'], 'offset' => $offset, 'limit' => $limit]
                ]);
                if (!$res['success']) {
                    return ['success' => false, 'message' => 'Failed to fetch rental SOs: ' . ($res['error'] ?? 'Unknown error')];
                }
                $orders = $res['result'] ?? [];
                foreach ($orders as $so) {
                    $pid = is_array($so['partner_id'] ?? null) ? $so['partner_id'][0] : null;
                    if ($pid) {
                        $partnersWithRentalSos[$pid] = true;
                    }
                    $soMeta[$so['id']] = ['partner_id' => $pid, 'lines' => $so['order_line'] ?? []];
                    foreach ($so['order_line'] ?? [] as $lid) {
                        $soLineIds[] = $lid;
                    }
                }
                if (count($orders) < $limit) {
                    break;
                }
                $offset += $limit;
            } while (true);

            $lineMap = !empty($soLineIds)
                ? $this->odooBatchRead('sale.order.line', $soLineIds, ['id', 'reserved_lot_ids'])
                : [];

            foreach ($soMeta as $soId => $meta) {
                $pid = $meta['partner_id'];
                foreach ($meta['lines'] as $lid) {
                    foreach ($lineMap[$lid]['reserved_lot_ids'] ?? [] as $rLotId) {
                        $rentalReservedLots[$soId][$rLotId] = true;
                        if ($pid) {
                            $lotPartnerReserved[$rLotId][$pid] = true;
                        }
                    }
                }
            }

            // 2. Scan all repair.orders with partner_id & lot_id and update htransaksi in bulk
            $roOffset = 0;
            $roLimit = 2000;
            $oriCount = 0;
            $gsCount = 0;
            $updatedRows = 0;

            do {
                $roRes = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'repair.order', 'search_read',
                    [[['partner_id', '!=', false], ['lot_id', '!=', false]]],
                    ['fields' => ['name', 'lot_id', 'partner_id', 'rental_id'], 'offset' => $roOffset, 'limit' => $roLimit, 'order' => 'id asc']
                ]);
                if (!$roRes['success']) {
                    return ['success' => false, 'message' => 'Failed to fetch repair orders: ' . ($roRes['error'] ?? 'Unknown error')];
                }
                $ros = $roRes['result'] ?? [];
                if (empty($ros)) {
                    break;
                }

                $statusMap = $this->evaluateUnitStatusFromMaps($ros, $rentalReservedLots, $lotPartnerReserved, $partnersWithRentalSos);
                $oriJobs = [];
                $gsJobs = [];
                foreach ($statusMap as $jobNo => $st) {
                    if ($st === 'Ori') {
                        $oriJobs[] = $jobNo;
                    } elseif ($st === 'GS') {
                        $gsJobs[] = $jobNo;
                    }
                }

                if (!empty($oriJobs)) {
                    foreach (array_chunk($oriJobs, 1000) as $chunk) {
                        $updatedRows += DB::table('htransaksi')->whereIn('nomor_job', $chunk)->update(['unit_status' => 'Ori']);
                    }
                    $oriCount += count($oriJobs);
                }
                if (!empty($gsJobs)) {
                    foreach (array_chunk($gsJobs, 1000) as $chunk) {
                        $updatedRows += DB::table('htransaksi')->whereIn('nomor_job', $chunk)->update(['unit_status' => 'GS']);
                    }
                    $gsCount += count($gsJobs);
                }

                if (count($ros) < $roLimit) {
                    break;
                }
                $roOffset += $roLimit;
            } while (true);

            return [
                'success' => true,
                'message' => "Backfill completed: {$oriCount} Ori JOs, {$gsCount} GS JOs ({$updatedRows} DB rows updated).",
                'ori_jobs' => $oriCount,
                'gs_jobs' => $gsCount,
                'updated_rows' => $updatedRows,
            ];
        } catch (\Exception $e) {
            Log::error('Backfill Unit Status Error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }

    /**
     * Convert an Odoo UTC datetime string to Asia/Jakarta (Y-m-d H:i:s).
     */
    private function convertOdooUtcToJakarta(?string $utcDateTime): ?string
    {
        if (empty($utcDateTime)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', $utcDateTime, 'UTC')
                ->setTimezone('Asia/Jakarta')
                ->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            return $utcDateTime;
        }
    }

    /**
     * Batch read an Odoo model by IDs in chunks of 2000.
     */
    private function odooBatchRead(string $model, array $ids, array $fields): array
    {
        $map = [];
        foreach (array_chunk(array_values(array_unique(array_filter($ids))), 2000) as $chunk) {
            $res = $this->odooCall('object', 'execute_kw', [
                $this->db, $this->uid, $this->apiKey,
                $model, 'read',
                [$chunk],
                ['fields' => $fields]
            ]);
            if (!$res['success']) {
                throw new \RuntimeException("Failed to fetch {$model} records: " . ($res['error'] ?? 'Unknown error'));
            }
            foreach ($res['result'] ?? [] as $row) {
                $map[$row['id']] = $row;
            }
        }
        return $map;
    }

    /**
     * Sync rental starts from Odoo to mobil_rental_starts (per vehicle + customer) and mobil (vehicle-level fallback).
     * - Per (vehicle, customer): km_start_sewa & rental_reference are strictly from the FIRST (earliest) non-cancelled /OUT/
     *   for that customer (preserving 0 if the first /OUT/ has km = 0); tanggal_start_sewa uses that customer's earliest
     *   non-cancelled SO actual_start_rental (falling back to that first /OUT/ date). Historical customers are preserved.
     * - Vehicle-level fallback on mobil: earliest non-cancelled SO actual_start_rental & first /OUT/ KM.
     */
    public function syncRentalStarts($sourceType = 'Manual'): array
    {
        if (!$this->setting) {
            return ['success' => false, 'message' => 'Odoo settings not configured.'];
        }

        try {
            $authData = $this->odooCall('common', 'authenticate', [$this->db, $this->user, $this->apiKey, (object)[]]);
            if (!$authData['success'] || empty($authData['result'])) {
                $errorMsg = $authData['error'] ?? 'Authentication failed';
                $this->logHistory($sourceType, 'Failed', 0, "Auth Error: " . $errorMsg);
                return ['success' => false, 'message' => "Odoo Auth Failed: $errorMsg"];
            }

            $this->uid = $authData['result'];

            $offset = 0;
            $limit = 2000;
            $outMoves = [];
            $pickingIds = [];

            do {
                $batch = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'stock.move.line', 'search_read',
                    [[
                        ['state', '=', 'done'],
                        ['reference', 'like', '/OUT/'],
                        ['lot_id', '!=', false]
                    ]],
                    [
                        'fields' => ['id', 'reference', 'lot_id', 'date', 'latest_km', 'picking_id'],
                        'order' => 'date asc, id asc',
                        'offset' => $offset,
                        'limit' => $limit
                    ]
                ]);

                if (!$batch['success']) {
                    return ['success' => false, 'message' => 'Failed to fetch stock move lines: ' . ($batch['error'] ?? 'Unknown error')];
                }

                $records = $batch['result'] ?? [];

                foreach ($records as $r) {
                    $lotName = is_array($r['lot_id']) ? ($r['lot_id'][1] ?? null) : null;
                    if (!$lotName) {
                        continue;
                    }

                    $pickingId = is_array($r['picking_id'] ?? null) ? ($r['picking_id'][0] ?? null) : null;
                    if ($pickingId) {
                        $pickingIds[$pickingId] = true;
                    }

                    $outMoves[] = [
                        'plate' => trim((string) $lotName),
                        'ref' => is_string($r['reference'] ?? null) ? $r['reference'] : null,
                        'date' => $this->convertOdooUtcToJakarta($r['date'] ?? null),
                        'km' => is_numeric($r['latest_km'] ?? null) ? (int) $r['latest_km'] : null,
                        'picking_id' => $pickingId,
                    ];
                }

                if (count($records) < $limit) {
                    break;
                }

                $offset += $limit;
            } while (true);

            $pickingMap = !empty($pickingIds)
                ? $this->odooBatchRead('stock.picking', array_keys($pickingIds), ['id', 'partner_id', 'sale_id'])
                : [];

            $saleIds = [];
            foreach ($pickingMap as $pick) {
                if (!empty($pick['sale_id']) && is_array($pick['sale_id'])) {
                    $saleIds[$pick['sale_id'][0]] = true;
                }
            }
            $saleOrderMap = !empty($saleIds)
                ? $this->odooBatchRead('sale.order', array_keys($saleIds), ['id', 'partner_id', 'team_id', 'actual_start_rental', 'actual_end_rental', 'state'])
                : [];

            // Also read active stock.lot.rental_id so latest_customer / start / end reflect live active contracts accurately
            $activeLotRentalByPlate = [];
            $activeSoIds = [];
            $lotOffset = 0;
            do {
                $lotBatch = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'stock.lot', 'search_read',
                    [[['rental_id', '!=', false]]],
                    ['fields' => ['name', 'rental_id'], 'offset' => $lotOffset, 'limit' => 2000],
                ]);
                if (!$lotBatch['success']) {
                    break;
                }
                $lotRows = $lotBatch['result'] ?? [];
                foreach ($lotRows as $lr) {
                    $pClean = strtoupper((string) preg_replace('/\s+/', '', trim((string) ($lr['name'] ?? ''))));
                    $rId = is_array($lr['rental_id'] ?? null) ? ($lr['rental_id'][0] ?? null) : null;
                    if ($pClean !== '' && $rId) {
                        $activeLotRentalByPlate[$pClean] = (int) $rId;
                        if (!isset($saleOrderMap[$rId])) {
                            $activeSoIds[$rId] = true;
                        }
                    }
                }
                if (count($lotRows) < 2000) {
                    break;
                }
                $lotOffset += 2000;
            } while (true);

            if (!empty($activeSoIds)) {
                $extraSos = $this->odooBatchRead('sale.order', array_keys($activeSoIds), ['id', 'partner_id', 'team_id', 'actual_start_rental', 'actual_end_rental', 'state']);
                foreach ($extraSos as $sid => $sRow) {
                    $saleOrderMap[$sid] = $sRow;
                }
            }

            // Preload Customer lookup maps (same [KODE] -> nama_customer priority as repair sync)
            $custByKode = [];
            $custByNama = [];
            foreach (\App\Models\Customer::select(['id', 'kode_customer', 'nama_customer'])->get() as $c) {
                $k = mb_strtoupper(trim((string) $c->kode_customer));
                if ($k !== '' && !isset($custByKode[$k])) {
                    $custByKode[$k] = (int) $c->id;
                }
                $n = mb_strtolower(trim((string) $c->nama_customer));
                if ($n !== '' && !isset($custByNama[$n])) {
                    $custByNama[$n] = (int) $c->id;
                }
            }

            $resolvePartnerMeta = function ($partner) use ($custByKode, $custByNama): ?array {
                if (!$partner || !is_array($partner) || empty($partner[0])) {
                    return null;
                }
                $partnerOdooId = (int) $partner[0];
                $partnerNameRaw = trim((string) ($partner[1] ?? ''));
                $kodeCustomer = '';
                $namaCustomer = $partnerNameRaw;

                if (preg_match('/^\[(.*?)\]\s*(.*)$/', $partnerNameRaw, $matches)) {
                    $kodeCustomer = trim($matches[1]);
                    $namaCustomer = trim($matches[2]);
                }

                $matchedCustId = null;
                if ($kodeCustomer !== '' && isset($custByKode[mb_strtoupper($kodeCustomer)])) {
                    $matchedCustId = $custByKode[mb_strtoupper($kodeCustomer)];
                } elseif ($namaCustomer !== '' && isset($custByNama[mb_strtolower($namaCustomer)])) {
                    $matchedCustId = $custByNama[mb_strtolower($namaCustomer)];
                } elseif (isset($custByKode['O-' . $partnerOdooId])) {
                    $matchedCustId = $custByKode['O-' . $partnerOdooId];
                }

                return [
                    'customer_key' => $matchedCustId !== null ? ('C:' . $matchedCustId) : ('O:' . $partnerOdooId),
                    'id_customer' => $matchedCustId,
                    'kode_customer' => $kodeCustomer !== '' ? mb_substr($kodeCustomer, 0, 100, 'UTF-8') : ('O-' . $partnerOdooId),
                    'nama_customer' => $namaCustomer !== '' ? mb_substr($namaCustomer, 0, 255, 'UTF-8') : null,
                ];
            };

            // Build per-(plate, customer) first /OUT/ map, latest-customer map, AND vehicle-level fallback map
            $vehicleRentals = [];
            $perCustomerRentals = [];
            $latestOutPairByPlate = [];

            foreach ($outMoves as $move) {
                $plateRaw = $move['plate'];
                $cleanPlate = strtoupper((string) preg_replace('/\s+/', '', $plateRaw));
                if ($cleanPlate === '') {
                    continue;
                }

                $pick = $move['picking_id'] ? ($pickingMap[$move['picking_id']] ?? null) : null;
                $saleId = ($pick && !empty($pick['sale_id']) && is_array($pick['sale_id'])) ? $pick['sale_id'][0] : null;
                $so = $saleId ? ($saleOrderMap[$saleId] ?? null) : null;

                // Skip /OUT/ movements belonging to cancelled Sale Orders
                if ($so && ($so['state'] ?? '') === 'cancel') {
                    continue;
                }

                $soStartDate = ($so && !empty($so['actual_start_rental']))
                    ? $this->convertOdooUtcToJakarta($so['actual_start_rental'])
                    : null;
                $soEndDate = ($so && !empty($so['actual_end_rental']))
                    ? $this->convertOdooUtcToJakarta($so['actual_end_rental'])
                    : null;
                $soSalesTeam = ($so && !empty($so['team_id']) && is_array($so['team_id']))
                    ? mb_substr(trim((string) ($so['team_id'][1] ?? '')), 0, 150, 'UTF-8')
                    : null;

                // Vehicle-level fallback: strictly first non-cancelled /OUT/ KM + earliest non-cancelled SO start date
                if (!isset($vehicleRentals[$cleanPlate])) {
                    $vehicleRentals[$cleanPlate] = [
                        'raw_plate' => $plateRaw,
                        'ref' => $move['ref'],
                        'date' => $soStartDate ?: $move['date'],
                        'has_so_date' => $soStartDate !== null,
                        'km' => $move['km'],
                    ];
                } elseif ($soStartDate !== null && (!$vehicleRentals[$cleanPlate]['has_so_date'] || $soStartDate < $vehicleRentals[$cleanPlate]['date'])) {
                    $vehicleRentals[$cleanPlate]['date'] = $soStartDate;
                    $vehicleRentals[$cleanPlate]['has_so_date'] = true;
                }

                // Resolve customer: prefer SO partner_id, fallback to picking partner_id
                $partner = ($so && is_array($so['partner_id'] ?? null))
                    ? $so['partner_id']
                    : (($pick && is_array($pick['partner_id'] ?? null)) ? $pick['partner_id'] : null);

                $meta = $resolvePartnerMeta($partner);
                if (!$meta) {
                    continue;
                }

                $customerKey = $meta['customer_key'];
                $pairKey = $cleanPlate . '|' . $customerKey;
                // Because $outMoves is ordered date asc, id asc, the last processed /OUT/ gives the latest customer
                $latestOutPairByPlate[$cleanPlate] = $pairKey;

                // Strictly keep the FIRST (earliest) /OUT/ KM & reference for this (vehicle, customer), keeping 0 as-is
                if (!isset($perCustomerRentals[$pairKey])) {
                    $perCustomerRentals[$pairKey] = [
                        'nomor_polisi' => $cleanPlate,
                        'customer_key' => $customerKey,
                        'id_customer' => $meta['id_customer'],
                        'kode_customer' => $meta['kode_customer'],
                        'nama_customer' => $meta['nama_customer'],
                        'sales_team' => $soSalesTeam,
                        'tanggal_start_sewa' => $soStartDate ?: $move['date'],
                        'tanggal_end_sewa' => $soEndDate,
                        'has_so_date' => $soStartDate !== null,
                        'km_start_sewa' => $move['km'],
                        'rental_reference' => $move['ref'],
                        'first_out_date' => $move['date'],
                    ];
                } else {
                    if ($soStartDate !== null && (!$perCustomerRentals[$pairKey]['has_so_date'] || $soStartDate < $perCustomerRentals[$pairKey]['tanggal_start_sewa'])) {
                        $perCustomerRentals[$pairKey]['tanggal_start_sewa'] = $soStartDate;
                        $perCustomerRentals[$pairKey]['has_so_date'] = true;
                    }
                    if ($soEndDate !== null && ($perCustomerRentals[$pairKey]['tanggal_end_sewa'] === null || $soEndDate > $perCustomerRentals[$pairKey]['tanggal_end_sewa'])) {
                        $perCustomerRentals[$pairKey]['tanggal_end_sewa'] = $soEndDate;
                    }
                    if ($soSalesTeam !== null && $soSalesTeam !== '') {
                        $perCustomerRentals[$pairKey]['sales_team'] = $soSalesTeam;
                    }
                }
            }

            // Build latest customer profile per plate (prefer active stock.lot.rental_id SO, fallback to latest /OUT/ customer)
            $latestProfileByPlate = [];
            $allPlatesForLatest = array_values(array_unique(array_merge(
                array_keys($latestOutPairByPlate),
                array_keys($activeLotRentalByPlate)
            )));

            foreach ($allPlatesForLatest as $cleanPlate) {
                $activeSoId = $activeLotRentalByPlate[$cleanPlate] ?? null;
                $activeSo = ($activeSoId && isset($saleOrderMap[$activeSoId]) && (($saleOrderMap[$activeSoId]['state'] ?? '') !== 'cancel'))
                    ? $saleOrderMap[$activeSoId]
                    : null;

                $latestOutPair = isset($latestOutPairByPlate[$cleanPlate]) ? ($perCustomerRentals[$latestOutPairByPlate[$cleanPlate]] ?? null) : null;

                if ($activeSo) {
                    $activeMeta = $resolvePartnerMeta($activeSo['partner_id'] ?? null);
                    $activePairKey = $activeMeta ? ($cleanPlate . '|' . $activeMeta['customer_key']) : null;
                    $activePair = ($activePairKey && isset($perCustomerRentals[$activePairKey])) ? $perCustomerRentals[$activePairKey] : null;

                    $startDt = !empty($activeSo['actual_start_rental'])
                        ? $this->convertOdooUtcToJakarta($activeSo['actual_start_rental'])
                        : ($activePair['tanggal_start_sewa'] ?? ($latestOutPair['tanggal_start_sewa'] ?? null));
                    $endDt = !empty($activeSo['actual_end_rental'])
                        ? $this->convertOdooUtcToJakarta($activeSo['actual_end_rental'])
                        : ($activePair['tanggal_end_sewa'] ?? ($latestOutPair['tanggal_end_sewa'] ?? null));
                    $kmStart = $activePair ? $activePair['km_start_sewa'] : ($latestOutPair['km_start_sewa'] ?? null);

                    $activeSalesTeam = (!empty($activeSo['team_id']) && is_array($activeSo['team_id']))
                        ? mb_substr(trim((string) ($activeSo['team_id'][1] ?? '')), 0, 150, 'UTF-8')
                        : ($activePair['sales_team'] ?? ($latestOutPair['sales_team'] ?? null));

                    $latestProfileByPlate[$cleanPlate] = [
                        'latest_customer' => $activeMeta['nama_customer'] ?? ($latestOutPair['nama_customer'] ?? null),
                        'latest_sales_team' => $activeSalesTeam !== '' ? $activeSalesTeam : null,
                        'latest_start_sewa' => $startDt,
                        'latest_end_sewa' => $endDt,
                        'latest_km_start_sewa' => $kmStart,
                    ];
                } elseif ($latestOutPair) {
                    $latestProfileByPlate[$cleanPlate] = [
                        'latest_customer' => $latestOutPair['nama_customer'],
                        'latest_sales_team' => !empty($latestOutPair['sales_team']) ? $latestOutPair['sales_team'] : null,
                        'latest_start_sewa' => $latestOutPair['tanggal_start_sewa'],
                        'latest_end_sewa' => $latestOutPair['tanggal_end_sewa'],
                        'latest_km_start_sewa' => $latestOutPair['km_start_sewa'],
                    ];
                }
            }

            // Build plate -> chassis & plate -> mobil IDs lookups in a single query (avoids 4,400+ full-table scans)
            $plateToChassis = [];
            $plateToMobilIds = [];
            foreach (Mobil::select(['id', 'nomor_polisi', 'nopol', 'nomor_chassis'])->get() as $m) {
                $ch = trim((string) $m->nomor_chassis);
                foreach ([$m->nomor_polisi, $m->nopol] as $pVal) {
                    $cp = strtoupper((string) preg_replace('/[\s\-]+/', '', (string) $pVal));
                    if ($cp === '') {
                        continue;
                    }
                    $plateToMobilIds[$cp][$m->id] = $m->id;
                    if ($ch !== '' && !isset($plateToChassis[$cp])) {
                        $plateToChassis[$cp] = $ch;
                    }
                }
            }

            $updatedCount = 0;
            $customerPairsSynced = 0;
            $hasLatestCols = \Illuminate\Support\Facades\Schema::hasColumn('mobil', 'latest_customer');
            $hasSalesTeamCol = \Illuminate\Support\Facades\Schema::hasColumn('mobil', 'latest_sales_team');
            $hasMrsEndCol = \Illuminate\Support\Facades\Schema::hasColumn('mobil_rental_starts', 'tanggal_end_sewa');
            $now = now();

            DB::beginTransaction();
            $allPlatesToUpdate = array_values(array_unique(array_merge(
                array_keys($vehicleRentals),
                array_keys($latestProfileByPlate)
            )));
            foreach ($allPlatesToUpdate as $cleanPlate) {
                $ids = array_values($plateToMobilIds[$cleanPlate] ?? []);
                if (empty($ids)) {
                    continue;
                }
                $updatePayload = [];
                if (isset($vehicleRentals[$cleanPlate])) {
                    $updatePayload['tanggal_start_sewa'] = $vehicleRentals[$cleanPlate]['date'];
                    $updatePayload['km_start_sewa'] = $vehicleRentals[$cleanPlate]['km'];
                    $updatePayload['rental_reference'] = $vehicleRentals[$cleanPlate]['ref'];
                }
                if ($hasLatestCols && isset($latestProfileByPlate[$cleanPlate])) {
                    $updatePayload['latest_customer'] = $latestProfileByPlate[$cleanPlate]['latest_customer'];
                    if ($hasSalesTeamCol) {
                        $updatePayload['latest_sales_team'] = $latestProfileByPlate[$cleanPlate]['latest_sales_team'] ?? null;
                    }
                    $updatePayload['latest_start_sewa'] = $latestProfileByPlate[$cleanPlate]['latest_start_sewa'];
                    $updatePayload['latest_end_sewa'] = $latestProfileByPlate[$cleanPlate]['latest_end_sewa'];
                    $updatePayload['latest_km_start_sewa'] = $latestProfileByPlate[$cleanPlate]['latest_km_start_sewa'];
                }
                if (!empty($updatePayload)) {
                    Mobil::whereIn('id', $ids)->update($updatePayload);
                    $updatedCount += count($ids);
                }
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('mobil_rental_starts') && !empty($perCustomerRentals)) {
                $upsertRows = [];
                foreach ($perCustomerRentals as $pair) {
                    $row = [
                        'nomor_polisi' => $pair['nomor_polisi'],
                        'nomor_chassis' => $plateToChassis[$pair['nomor_polisi']] ?? null,
                        'customer_key' => $pair['customer_key'],
                        'id_customer' => $pair['id_customer'],
                        'kode_customer' => $pair['kode_customer'],
                        'nama_customer' => $pair['nama_customer'],
                        'tanggal_start_sewa' => $pair['tanggal_start_sewa'],
                        'km_start_sewa' => $pair['km_start_sewa'],
                        'rental_reference' => $pair['rental_reference'],
                        'first_out_date' => $pair['first_out_date'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if ($hasMrsEndCol) {
                        $row['tanggal_end_sewa'] = $pair['tanggal_end_sewa'];
                    }
                    $upsertRows[] = $row;
                }

                $updateCols = ['nomor_chassis', 'id_customer', 'kode_customer', 'nama_customer', 'tanggal_start_sewa', 'km_start_sewa', 'rental_reference', 'first_out_date', 'updated_at'];
                if ($hasMrsEndCol) {
                    $updateCols[] = 'tanggal_end_sewa';
                }

                foreach (array_chunk($upsertRows, 500) as $chunk) {
                    \App\Models\MobilRentalStart::upsert(
                        $chunk,
                        ['nomor_polisi', 'customer_key'],
                        $updateCols
                    );
                }
                $customerPairsSynced = count($upsertRows);
            }
            DB::commit();

            $this->logHistory($sourceType, 'Success', $updatedCount, "Synced rental starts for {$updatedCount} vehicle records (" . count($vehicleRentals) . " unique plates, {$customerPairsSynced} per-customer rental starts).");

            return [
                'success' => true,
                'message' => "Successfully synced rental starts for {$updatedCount} vehicles ({$customerPairsSynced} customer-vehicle pairs).",
                'total_unique_plates' => count($vehicleRentals),
                'updated_vehicles' => $updatedCount,
                'customer_pairs_synced' => $customerPairsSynced,
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Rental Start Sync Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }

    /**
     * Sync Historical Ban (historical.tire) and Historical Aki (historical.accumulator) from Odoo
     * for dates >= 2025-05-01 (WIB), preserving all pre-2025-05-01 legacy Rentcar rows untouched.
     */
    public function syncTireBatteryHistory(string $sourceType = 'Manual'): array
    {
        if (!$this->setting) {
            return ['success' => false, 'message' => 'Odoo settings not configured.'];
        }

        try {
            $authData = $this->odooCall('common', 'authenticate', [$this->db, $this->user, $this->apiKey, (object)[]]);
            if (!$authData['success'] || empty($authData['result'])) {
                $errorMsg = $authData['error'] ?? 'Authentication failed';
                $this->logHistory($sourceType, 'Failed', 0, "Tire/Battery Auth Error: {$errorMsg}");
                return ['success' => false, 'message' => "Odoo Auth Failed: {$errorMsg}"];
            }
            $this->uid = $authData['result'];

            $cutoffWib = \App\Models\TireBatteryHistory::ODOO_CUTOFF_DATE; // '2025-05-01'
            // 2025-05-01 00:00:00 WIB == 2025-04-30 17:00:00 UTC
            $cutoffUtc = '2025-04-30 17:00:00';

            $tires = [];
            $offset = 0;
            $limit = 2000;
            do {
                $res = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'historical.tire', 'search_read',
                    [[['tires_date', '>=', $cutoffUtc]]],
                    [
                        'fields' => ['id', 'tires_date', 'lot_id', 'tires_product_id', 'tires_brand', 'tires_code', 'tires_km', 'tires_note', 'write_date'],
                        'order' => 'id asc',
                        'offset' => $offset,
                        'limit' => $limit,
                    ],
                ]);
                if (!$res['success']) {
                    throw new \RuntimeException('Failed to fetch historical.tire: ' . ($res['error'] ?? 'Unknown error'));
                }
                $batch = $res['result'] ?? [];
                foreach ($batch as $row) {
                    $tires[] = $row;
                }
                if (count($batch) < $limit) {
                    break;
                }
                $offset += $limit;
            } while (true);

            $accus = [];
            $offset = 0;
            do {
                $res = $this->odooCall('object', 'execute_kw', [
                    $this->db, $this->uid, $this->apiKey,
                    'historical.accumulator', 'search_read',
                    [[['accumulator_date', '>=', $cutoffUtc]]],
                    [
                        'fields' => ['id', 'accumulator_date', 'lot_id', 'accumulator_product_id', 'accumulator_brand', 'accumulator_code', 'accumulator_km', 'write_date'],
                        'order' => 'id asc',
                        'offset' => $offset,
                        'limit' => $limit,
                    ],
                ]);
                if (!$res['success']) {
                    throw new \RuntimeException('Failed to fetch historical.accumulator: ' . ($res['error'] ?? 'Unknown error'));
                }
                $batch = $res['result'] ?? [];
                foreach ($batch as $row) {
                    $accus[] = $row;
                }
                if (count($batch) < $limit) {
                    break;
                }
                $offset += $limit;
            } while (true);

            // Batch-read stock.lot metadata (plate, chassis/ref, model/product_id)
            $lotIds = [];
            foreach ($tires as $r) {
                if (is_array($r['lot_id'] ?? null) && !empty($r['lot_id'][0])) {
                    $lotIds[(int) $r['lot_id'][0]] = true;
                }
            }
            foreach ($accus as $r) {
                if (is_array($r['lot_id'] ?? null) && !empty($r['lot_id'][0])) {
                    $lotIds[(int) $r['lot_id'][0]] = true;
                }
            }

            $lotMeta = [];
            if (!empty($lotIds)) {
                $lotRecords = $this->odooBatchRead('stock.lot', array_keys($lotIds), ['id', 'name', 'ref', 'product_id']);
                foreach ($lotRecords as $lid => $lr) {
                    $lotMeta[$lid] = [
                        'plate' => \App\Models\TireBatteryHistory::normalizePlate((string) ($lr['name'] ?? '')),
                        'chassis' => is_string($lr['ref'] ?? null) ? strtoupper(trim($lr['ref'])) : '',
                        'model' => is_array($lr['product_id'] ?? null) ? trim((string) ($lr['product_id'][1] ?? '')) : '',
                    ];
                }
            }

            // Fallback lookup from local mobil table by normalized plate
            $mobilByPlate = [];
            foreach (Mobil::select(['nomor_polisi', 'nopol', 'nomor_chassis', 'model'])->get() as $m) {
                foreach ([$m->nomor_polisi, $m->nopol] as $pVal) {
                    $np = \App\Models\TireBatteryHistory::normalizePlate($pVal);
                    if ($np !== '' && !isset($mobilByPlate[$np])) {
                        $mobilByPlate[$np] = [
                            'chassis' => strtoupper(trim((string) ($m->nomor_chassis ?? ''))),
                            'model' => trim((string) ($m->model ?? '')),
                        ];
                    }
                }
            }

            $now = now();
            $upsertRows = [];
            $banCount = 0;
            $akiCount = 0;

            $parseWibDate = function ($raw): ?string {
                if (empty($raw) || !is_string($raw)) {
                    return null;
                }
                try {
                    if (strlen($raw) === 10) {
                        return $raw;
                    }
                    return Carbon::createFromFormat('Y-m-d H:i:s', $raw, 'UTC')
                        ->setTimezone('Asia/Jakarta')
                        ->format('Y-m-d');
                } catch (\Throwable $e) {
                    return substr($raw, 0, 10);
                }
            };

            foreach ($tires as $row) {
                $txDate = $parseWibDate($row['tires_date'] ?? null);
                if (!$txDate || $txDate < $cutoffWib) {
                    continue;
                }
                $lotId = is_array($row['lot_id'] ?? null) ? (int) ($row['lot_id'][0] ?? 0) : 0;
                $rawPlate = is_array($row['lot_id'] ?? null) ? (string) ($row['lot_id'][1] ?? '') : '';
                $plate = ($lotMeta[$lotId]['plate'] ?? '') ?: \App\Models\TireBatteryHistory::normalizePlate($rawPlate);
                if ($plate === '') {
                    continue;
                }
                $chassis = ($lotMeta[$lotId]['chassis'] ?? '') ?: ($mobilByPlate[$plate]['chassis'] ?? '');
                $model = ($lotMeta[$lotId]['model'] ?? '') ?: ($mobilByPlate[$plate]['model'] ?? '');
                $product = is_array($row['tires_product_id'] ?? null) ? trim((string) ($row['tires_product_id'][1] ?? '')) : '';
                $brand = is_string($row['tires_brand'] ?? null) ? trim($row['tires_brand']) : '';
                $code = is_string($row['tires_code'] ?? null) ? trim($row['tires_code']) : '';
                $note = is_string($row['tires_note'] ?? null) ? trim($row['tires_note']) : '';
                $km = is_numeric($row['tires_km'] ?? null) ? max(0, (int) round((float) $row['tires_km'])) : 0;
                $writeDate = !empty($row['write_date']) && is_string($row['write_date']) ? $this->convertOdooUtcToJakarta($row['write_date']) : null;

                $upsertRows[] = [
                    'source' => 'odoo',
                    'source_key' => 'ODOO:BAN:' . (int) $row['id'],
                    'type' => \App\Models\TireBatteryHistory::TYPE_BAN,
                    'transaction_date' => $txDate,
                    'nomor_polisi' => mb_substr($plate, 0, 30, 'UTF-8'),
                    'nomor_chassis' => $chassis !== '' ? mb_substr($chassis, 0, 75, 'UTF-8') : null,
                    'model' => $model !== '' ? mb_substr($this->sanitizeText($model), 0, 150, 'UTF-8') : null,
                    'posisi_km' => $km,
                    'position_or_product' => $product !== '' ? mb_substr($this->sanitizeText($product), 0, 255, 'UTF-8') : null,
                    'brand' => $brand !== '' ? mb_substr($this->sanitizeText($brand), 0, 120, 'UTF-8') : null,
                    'code' => $code !== '' ? mb_substr($this->sanitizeText($code), 0, 150, 'UTF-8') : null,
                    'note' => $note !== '' ? $this->sanitizeText($note) : null,
                    'odoo_id' => (int) $row['id'],
                    'odoo_lot_id' => $lotId ?: null,
                    'odoo_write_date' => $writeDate,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $banCount++;
            }

            foreach ($accus as $row) {
                $txDate = $parseWibDate($row['accumulator_date'] ?? null);
                if (!$txDate || $txDate < $cutoffWib) {
                    continue;
                }
                $lotId = is_array($row['lot_id'] ?? null) ? (int) ($row['lot_id'][0] ?? 0) : 0;
                $rawPlate = is_array($row['lot_id'] ?? null) ? (string) ($row['lot_id'][1] ?? '') : '';
                $plate = ($lotMeta[$lotId]['plate'] ?? '') ?: \App\Models\TireBatteryHistory::normalizePlate($rawPlate);
                if ($plate === '') {
                    continue;
                }
                $chassis = ($lotMeta[$lotId]['chassis'] ?? '') ?: ($mobilByPlate[$plate]['chassis'] ?? '');
                $model = ($lotMeta[$lotId]['model'] ?? '') ?: ($mobilByPlate[$plate]['model'] ?? '');
                $product = is_array($row['accumulator_product_id'] ?? null) ? trim((string) ($row['accumulator_product_id'][1] ?? '')) : '';
                $brand = is_string($row['accumulator_brand'] ?? null) ? trim($row['accumulator_brand']) : '';
                $code = is_string($row['accumulator_code'] ?? null) ? trim($row['accumulator_code']) : '';
                $km = is_numeric($row['accumulator_km'] ?? null) ? max(0, (int) round((float) $row['accumulator_km'])) : 0;
                $writeDate = !empty($row['write_date']) && is_string($row['write_date']) ? $this->convertOdooUtcToJakarta($row['write_date']) : null;

                $upsertRows[] = [
                    'source' => 'odoo',
                    'source_key' => 'ODOO:AKI:' . (int) $row['id'],
                    'type' => \App\Models\TireBatteryHistory::TYPE_AKI,
                    'transaction_date' => $txDate,
                    'nomor_polisi' => mb_substr($plate, 0, 30, 'UTF-8'),
                    'nomor_chassis' => $chassis !== '' ? mb_substr($chassis, 0, 75, 'UTF-8') : null,
                    'model' => $model !== '' ? mb_substr($this->sanitizeText($model), 0, 150, 'UTF-8') : null,
                    'posisi_km' => $km,
                    'position_or_product' => $product !== '' ? mb_substr($this->sanitizeText($product), 0, 255, 'UTF-8') : null,
                    'brand' => $brand !== '' ? mb_substr($this->sanitizeText($brand), 0, 120, 'UTF-8') : null,
                    'code' => $code !== '' ? mb_substr($this->sanitizeText($code), 0, 150, 'UTF-8') : null,
                    'note' => null,
                    'odoo_id' => (int) $row['id'],
                    'odoo_lot_id' => $lotId ?: null,
                    'odoo_write_date' => $writeDate,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $akiCount++;
            }

            DB::beginTransaction();
            foreach (array_chunk($upsertRows, 500) as $chunk) {
                \App\Models\TireBatteryHistory::upsert(
                    $chunk,
                    ['source_key'],
                    [
                        'transaction_date',
                        'nomor_polisi',
                        'nomor_chassis',
                        'model',
                        'posisi_km',
                        'position_or_product',
                        'brand',
                        'code',
                        'note',
                        'odoo_lot_id',
                        'odoo_write_date',
                        'updated_at',
                    ]
                );
            }
            DB::commit();

            $total = $banCount + $akiCount;
            $this->logHistory($sourceType, 'Success', $total, "Synced {$banCount} Historical Ban & {$akiCount} Historical Aki records from Odoo (>= {$cutoffWib}).");

            return [
                'success' => true,
                'message' => "Berhasil sync {$total} data dari Odoo (>= {$cutoffWib}): {$banCount} Ban, {$akiCount} Aki.",
                'ban_count' => $banCount,
                'aki_count' => $akiCount,
                'total' => $total,
            ];
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            Log::error("Tire/Battery Sync Error: " . $e->getMessage());
            $this->logHistory($sourceType, 'Failed', 0, 'Tire/Battery Sync Error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }


    private function logHistory($source, $status, $items, $details)
    {
        ImportHistory::create([
            'source' => "Odoo ($source)",
            'status' => $status,
            'items' => $items,
            'details' => $details
        ]);
    }

    private function formatRepairNotes(?string $html): string
    {
        if (empty($html)) {
            return '';
        }
        // Preserve line breaks at block boundaries before stripping HTML tags
        $withBreaks = preg_replace('/<\s*(br|\/p|\/div|\/li|\/tr)\b[^>]*>/i', "\n", $html);
        $stripped = strip_tags($withBreaks ?? $html);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = str_replace("\xC2\xA0", ' ', $decoded);
        $lines = array_map(fn($line) => trim((string) preg_replace('/[ \t]+/', ' ', $line)), explode("\n", $decoded));
        $normalized = implode("\n", array_values(array_filter($lines, fn($l) => $l !== '')));
        return $this->sanitizeText($normalized);
    }

    private function sanitizeText(string $text): string
    {
        // Remove invalid UTF-8 sequences
        $clean = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        // Remove non-printable and invalid XML/JSON characters
        $clean = preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $clean ?? '');
        return $clean ?? '';
    }
}
