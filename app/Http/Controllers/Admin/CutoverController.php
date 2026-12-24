<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OdooSetting;
use App\Models\User;
use App\Models\UserSession;
use App\Services\OdooSyncService;
use App\Support\CutoverControl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CutoverController extends Controller
{
    public function index()
    {
        $odooSetting = OdooSetting::first();
        $syncInfo = CutoverControl::syncLockInfo();
        $activeNonAdminSessions = $this->countActiveNonAdminSessions();

        return view('admin.cutover.index', [
            'maintenanceMode' => CutoverControl::isMaintenanceMode(),
            'maintenanceMessage' => CutoverControl::maintenanceMessage(),
            'syncFrozen' => CutoverControl::isSyncFrozen(),
            'redirectEnabled' => CutoverControl::isRedirectEnabled(),
            'redirectUrl' => CutoverControl::redirectUrl(),
            'syncInfo' => $syncInfo,
            'autoSyncEnabled' => (bool) ($odooSetting?->enable_auto_sync ?? false),
            'activeNonAdminSessions' => $activeNonAdminSessions,
            'adminBypassUrl' => route('login') . '?admin=1',
        ]);
    }

    public function toggle(Request $request)
    {
        $validated = $request->validate([
            'feature' => 'required|in:maintenance_mode,sync_frozen,redirect_enabled',
            'enabled' => 'required|in:0,1',
        ]);

        $feature = $validated['feature'];
        $enable = $validated['enabled'] === '1';

        if ($feature === 'maintenance_mode') {
            CutoverControl::set(CutoverControl::KEY_MAINTENANCE_MODE, $enable ? '1' : '0');
            if ($enable) {
                $kicked = $this->terminateNonAdminSessions();
                return back()->with('success', "Maintenance Mode AKTIF — hanya Admin yang bisa login ({$kicked} sesi non-admin telah dikeluarkan).");
            }
            return back()->with('success', 'Maintenance Mode NONAKTIF — semua user dapat login kembali.');
        }

        if ($feature === 'sync_frozen') {
            CutoverControl::set(CutoverControl::KEY_SYNC_FROZEN, $enable ? '1' : '0');
            if ($enable) {
                // Also pause scheduled auto-sync flag for double protection
                $odooSetting = OdooSetting::first();
                if ($odooSetting && $odooSetting->enable_auto_sync) {
                    $odooSetting->update(['enable_auto_sync' => false]);
                }
                $info = CutoverControl::syncLockInfo();
                if ($info['running']) {
                    return back()->with('warning', 'Sync Freeze AKTIF — tidak ada sync baru yang akan berjalan, namun 1 sync masih berlangsung. Tunggu status berubah menjadi AMAN UNTUK BACKUP sebelum membuat backup.');
                }
                return back()->with('success', 'Sync Freeze AKTIF & 0 sync sedang berjalan — AMAN UNTUK BACKUP sekarang!');
            }
            return back()->with('success', 'Sync Freeze NONAKTIF — sinkronisasi manual dapat dijalankan kembali (aktifkan Auto-Sync di Maintenance Config jika diperlukan).');
        }

        if ($feature === 'redirect_enabled') {
            if ($enable) {
                $url = trim((string) $request->input('redirect_url', CutoverControl::redirectUrl()));
                if ($url !== '') {
                    CutoverControl::set(CutoverControl::KEY_REDIRECT_URL, $url);
                }
                if (!CutoverControl::isValidRedirectUrl(CutoverControl::redirectUrl())) {
                    return back()->with('error', 'Masukkan URL tujuan HARENT Portal yang valid (diawali https:// atau http://) sebelum menyalakan Auto-Redirect.');
                }
                CutoverControl::set(CutoverControl::KEY_REDIRECT_ENABLED, '1');
                $kicked = $this->terminateNonAdminSessions();
                return back()->with('success', "Auto-Redirect AKTIF menuju " . CutoverControl::redirectUrl() . " ({$kicked} sesi non-admin telah dikeluarkan). Login Admin tetap bisa melalui /login?admin=1.");
            }
            CutoverControl::set(CutoverControl::KEY_REDIRECT_ENABLED, '0');
            return back()->with('success', 'Auto-Redirect NONAKTIF.');
        }

        return back();
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'maintenance_message' => 'nullable|string|max:500',
            'redirect_url' => 'nullable|url:http,https|max:500',
        ]);

        CutoverControl::set(
            CutoverControl::KEY_MAINTENANCE_MESSAGE,
            trim((string) ($validated['maintenance_message'] ?? '')) ?: CutoverControl::DEFAULT_MAINTENANCE_MESSAGE
        );

        $redirectUrl = trim((string) ($validated['redirect_url'] ?? ''));
        CutoverControl::set(CutoverControl::KEY_REDIRECT_URL, $redirectUrl);

        if ($redirectUrl === '' && CutoverControl::isRedirectToggleRawOn()) {
            CutoverControl::set(CutoverControl::KEY_REDIRECT_ENABLED, '0');
        }

        return back()->with('success', 'Pesan Maintenance & URL Redirect HARENT Portal berhasil disimpan.');
    }

    public function status()
    {
        $syncInfo = CutoverControl::syncLockInfo();
        return response()->json([
            'maintenance_mode' => CutoverControl::isMaintenanceMode(),
            'sync_frozen' => CutoverControl::isSyncFrozen(),
            'redirect_enabled' => CutoverControl::isRedirectEnabled(),
            'sync' => $syncInfo,
            'active_non_admin_sessions' => $this->countActiveNonAdminSessions(),
        ]);
    }

    /**
     * Immediately clear non-admin sessions in user_sessions (and DB sessions table if database driver).
     * Non-admin file/cookie sessions are also logged out immediately on their next request by EnforceCutoverControls.
     */
    private function terminateNonAdminSessions(): int
    {
        $nonAdminIds = User::where('role', '!=', 'admin')->pluck('id')->all();
        if (empty($nonAdminIds)) {
            return 0;
        }

        $count = 0;
        try {
            $count = UserSession::whereIn('user_id', $nonAdminIds)
                ->where('is_current', true)
                ->update(['is_current' => false]);
        } catch (\Throwable $e) {
            // Ignore if table unavailable
        }

        try {
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->whereIn('user_id', $nonAdminIds)->delete();
            }
        } catch (\Throwable $e) {
            // Ignore if file session driver
        }

        return $count;
    }

    private function countActiveNonAdminSessions(): int
    {
        try {
            $nonAdminIds = User::where('role', '!=', 'admin')->pluck('id')->all();
            if (empty($nonAdminIds)) {
                return 0;
            }
            return UserSession::whereIn('user_id', $nonAdminIds)
                ->where('is_current', true)
                ->where('last_active_at', '>=', now()->subHours(2))
                ->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
