<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\OdooSetting;
use App\Models\ImportHistory;
use App\Services\OdooSyncService;
use Illuminate\Support\Facades\Http;

class OdooSettingController extends Controller
{
    public function index()
    {
        $setting = OdooSetting::first();
        $histories = ImportHistory::orderBy('created_at', 'desc')->paginate(10);
        return view('odoo.settings', compact('setting', 'histories'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'odoo_url' => 'nullable|url',
            'database' => 'nullable|string',
            'user_email' => 'nullable|email',
            'api_key' => 'nullable|string',
            'enable_auto_sync' => 'boolean',
            'sync_interval' => 'nullable|string',
        ]);
        
        $data['enable_auto_sync'] = $request->has('enable_auto_sync');

        $setting = OdooSetting::first();
        if ($setting) {
            $setting->update($data);
        } else {
            OdooSetting::create($data);
        }

        return redirect()->back()->with('success', 'Odoo configuration saved successfully.');
    }

    public function testConnection(Request $request)
    {
        $url = rtrim($request->odoo_url, '/');
        $database = $request->database;
        $username = $request->user_email;
        $password = $request->api_key;

        if (!$url || !$database || !$username || !$password) {
            return response()->json(['success' => false, 'message' => 'Please provide URL, Database, Email, and API Key to test the connection.']);
        }

        try {
            // Odoo XML-RPC authentication test endpoint equivalent via JSON-RPC
            // We'll send a basic JSON-RPC authentication request to Odoo's common endpoint
            $response = Http::when(app()->environment('local'), function ($request) {
                return $request->withoutVerifying();
            })->post("{$url}/jsonrpc", [
                'jsonrpc' => '2.0',
                'method' => 'call',
                'params' => [
                    'service' => 'common',
                    'method' => 'authenticate',
                    'args' => [$database, $username, $password, (object)[]],
                ],
                'id' => uniqid(),
            ]);

            $result = $response->json();

            if (isset($result['error'])) {
                $errorMsg = $result['error']['data']['message'] ?? $result['error']['message'] ?? 'Unknown Odoo Error';
                return response()->json(['success' => false, 'message' => 'Odoo Error: ' . $errorMsg]);
            }

            if (isset($result['result']) && $result['result']) {
                // If it returns a UID (integer > 0), authentication succeeded
                return response()->json(['success' => true, 'message' => 'Connection successful!']);
            } else {
                return response()->json(['success' => false, 'message' => 'Authentication failed. Please check your credentials.']);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Connection failed: ' . $e->getMessage()]);
        }
    }

    public function syncNow(Request $request)
    {
        set_time_limit(0);

        $syncToken = trim((string) $request->input('sync_token', ''));
        if ($syncToken === '') {
            $syncToken = 'manual_' . ($request->user()?->id ?? 'guest');
        }
        $syncToken = mb_substr($syncToken, 0, 64, 'UTF-8');

        $phase = (string) $request->input('phase', 'ro');
        if ($phase === 'abort') {
            OdooSyncService::releaseSyncLock($syncToken);
            return response()->json(['success' => true, 'message' => 'Sync lock released.']);
        }

        if (\App\Support\CutoverControl::isSyncFrozen()) {
            return response()->json([
                'success' => false,
                'frozen' => true,
                'message' => 'Sinkronisasi sedang dibekukan (Cutover Sync Freeze AKTIF). Nonaktifkan Sync Freeze di menu Admin -> Migration / Cutover untuk menjalankan sync.',
            ], 423);
        }

        if (!OdooSyncService::acquireSyncLock($syncToken, 180)) {
            return response()->json([
                'success' => false,
                'locked' => true,
                'message' => 'Sinkronisasi lain sedang berjalan (scheduler atau tab lain). Mohon tunggu 1-2 menit lalu coba lagi.',
            ], 409);
        }

        try {
            $isFullSync = $request->input('isFullSync') == '1';
            $offset = max(0, (int) $request->input('offset', 0));
            $syncStartedAt = trim((string) $request->input('sync_started_at', ''));
            $service = new OdooSyncService();

            // Cloudflare-safe phased execution: ROs (200/batch) -> Bills (200/batch) -> Vehicles (500/batch) -> Rental Starts
            if ($phase === 'ro' || $phase === 'all') {
                $result = $service->sync('Manual', null, $isFullSync, 'ro', $offset, 200, false);
                if (empty($result['success'])) {
                    return response()->json($result, 500);
                }

                if (!empty($result['hasMore'])) {
                    return response()->json([
                        'success' => true,
                        'message' => $result['message'] ?? 'Job Orders batch synced.',
                        'items' => (int) ($result['items'] ?? 0),
                        'hasMore' => true,
                        'nextOffset' => (int) ($result['nextOffset'] ?? ($offset + 200)),
                        'phase' => 'ro',
                    ]);
                }

                return response()->json([
                    'success' => true,
                    'message' => $result['message'] ?? 'Job Orders complete. Moving to Vendor Bills...',
                    'items' => (int) ($result['items'] ?? 0),
                    'hasMore' => true,
                    'nextOffset' => 0,
                    'phase' => 'move',
                ]);
            }

            if ($phase === 'move') {
                $result = $service->sync('Manual', null, $isFullSync, 'move', $offset, 200, false);
                if (empty($result['success'])) {
                    return response()->json($result, 500);
                }

                if (!empty($result['hasMore'])) {
                    return response()->json([
                        'success' => true,
                        'message' => $result['message'] ?? 'Vendor Bills batch synced.',
                        'items' => (int) ($result['items'] ?? 0),
                        'hasMore' => true,
                        'nextOffset' => (int) ($result['nextOffset'] ?? ($offset + 200)),
                        'phase' => 'move',
                    ]);
                }

                return response()->json([
                    'success' => true,
                    'message' => $result['message'] ?? 'Vendor Bills complete. Syncing Vehicles...',
                    'items' => (int) ($result['items'] ?? 0),
                    'hasMore' => true,
                    'nextOffset' => 0,
                    'phase' => 'vehicles',
                ]);
            }

            if ($phase === 'vehicles') {
                $result = $service->syncVehicles('Manual', $offset, 500);
                if (empty($result['success'])) {
                    return response()->json($result, 500);
                }

                if (!empty($result['hasMore'])) {
                    return response()->json([
                        'success' => true,
                        'message' => $result['message'] ?? 'Vehicles batch synced.',
                        'items' => (int) ($result['items'] ?? 0),
                        'hasMore' => true,
                        'nextOffset' => (int) ($result['nextOffset'] ?? ($offset + 500)),
                        'phase' => 'vehicles',
                    ]);
                }

                return response()->json([
                    'success' => true,
                    'message' => $result['message'] ?? 'Vehicles complete. Syncing Rental Starts & KM...',
                    'items' => (int) ($result['items'] ?? 0),
                    'hasMore' => true,
                    'nextOffset' => 0,
                    'phase' => 'rental_starts',
                ]);
            }

            if ($phase === 'rental_starts') {
                $result = $service->syncRentalStarts('Manual');
                if (empty($result['success'])) {
                    return response()->json($result, 500);
                }

                $setting = OdooSetting::first();
                if ($setting) {
                    $setting->update(['last_sync' => $syncStartedAt !== '' ? $syncStartedAt : now()]);
                }
                OdooSyncService::releaseSyncLock($syncToken);

                return response()->json([
                    'success' => true,
                    'message' => $result['message'] ?? 'Synchronization finished successfully.',
                    'items' => 0,
                    'hasMore' => false,
                    'nextOffset' => 0,
                    'phase' => 'done',
                ]);
            }

            OdooSyncService::releaseSyncLock($syncToken);
            return response()->json(['success' => false, 'message' => "Invalid sync phase: {$phase}"], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sync error: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getSyncCounts(Request $request)
    {
        if (\App\Support\CutoverControl::isSyncFrozen()) {
            return response()->json([
                'success' => false,
                'frozen' => true,
                'message' => 'Sinkronisasi sedang dibekukan (Cutover Sync Freeze AKTIF).',
            ], 423);
        }

        $syncToken = trim((string) $request->input('sync_token', ''));
        if (OdooSyncService::isSyncLockedByOther($syncToken !== '' ? $syncToken : null)) {
            return response()->json([
                'success' => false,
                'locked' => true,
                'message' => 'Sinkronisasi lain sedang berjalan (scheduler atau tab lain). Mohon tunggu 1-2 menit lalu coba lagi.',
            ], 409);
        }

        $isFullSync = $request->get('isFullSync') == '1';
        $service = new OdooSyncService();
        $stats = $service->getSyncStats(null, $isFullSync);

        return response()->json($stats, !empty($stats['success']) ? 200 : 500);
    }


    public function syncStatus()
    {
        $latest = ImportHistory::latest()->first();
        return response()->json([
            'latest_id' => $latest?->id ?? 0,
            'status'    => $latest?->status ?? null,
            'items'     => $latest?->items ?? 0,
            'message'   => $latest?->details ?? '',
        ]);
    }

    public function syncRentalStartsNow()
    {
        if (\App\Support\CutoverControl::isSyncFrozen()) {
            return response()->json([
                'success' => false,
                'frozen' => true,
                'message' => 'Sinkronisasi sedang dibekukan (Cutover Sync Freeze AKTIF).',
            ], 423);
        }

        set_time_limit(0);
        try {
            $service = new \App\Services\OdooSyncService();
            $result = $service->syncRentalStarts('Manual UI');
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sync error: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function syncTireBatteryNow()
    {
        if (\App\Support\CutoverControl::isSyncFrozen()) {
            return response()->json([
                'success' => false,
                'frozen' => true,
                'message' => 'Sinkronisasi sedang dibekukan (Cutover Sync Freeze AKTIF).',
            ], 423);
        }

        set_time_limit(0);
        try {
            $service = new \App\Services\OdooSyncService();
            $result = $service->syncTireBatteryHistory('Manual UI');
            return response()->json($result, !empty($result['success']) ? 200 : 500);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sync error: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function importLegacyTireBattery(Request $request)
    {
        set_time_limit(0);

        $request->validate([
            'legacy_sql_file' => 'required|file|max:51200',
        ]);

        $file = $request->file('legacy_sql_file');
        $originalName = basename($file->getClientOriginalName());
        $lower = strtolower($originalName);

        if (!str_ends_with($lower, '.sql') && !str_ends_with($lower, '.sql.gz')) {
            return redirect()->back()->with('error', "Format file tidak didukung: {$originalName}. Harap unggah file .sql atau .sql.gz (history_ban.sql).");
        }

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $safeName = uniqid('legacy_ban_aki_') . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
        $tempPath = $tempDir . DIRECTORY_SEPARATOR . $safeName;
        $file->move($tempDir, $safeName);

        try {
            $importer = new \App\Services\LegacyTireBatteryImportService();
            $res = $importer->importFromSqlFile($tempPath);

            return redirect()->back()->with('success', $res['message']);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Import Legacy Ban & Aki gagal: ' . $e->getMessage());
        } finally {
            if (file_exists($tempPath)) {
                @unlink($tempPath);
            }
        }
    }
}
