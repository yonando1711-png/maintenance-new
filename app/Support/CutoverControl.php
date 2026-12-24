<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\OdooSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CutoverControl
{
    public const KEY_MAINTENANCE_MODE = 'cutover_maintenance_mode';
    public const KEY_MAINTENANCE_MESSAGE = 'cutover_maintenance_message';
    public const KEY_SYNC_FROZEN = 'cutover_sync_frozen';
    public const KEY_REDIRECT_ENABLED = 'cutover_redirect_enabled';
    public const KEY_REDIRECT_URL = 'cutover_redirect_url';

    public const DEFAULT_MAINTENANCE_MESSAGE = 'Aplikasi sedang dalam tahap maintenance / migrasi ke HARENT Portal. Hanya Administrator yang dapat login saat ini.';

    private static ?array $cache = null;

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    /**
     * Load all cutover flags once per request (fails safely to all-OFF if settings table is unavailable).
     *
     * @return array<string, string>
     */
    private static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        try {
            $rows = DB::table('settings')
                ->whereIn('key', [
                    self::KEY_MAINTENANCE_MODE,
                    self::KEY_MAINTENANCE_MESSAGE,
                    self::KEY_SYNC_FROZEN,
                    self::KEY_REDIRECT_ENABLED,
                    self::KEY_REDIRECT_URL,
                ])
                ->pluck('value', 'key')
                ->all();

            self::$cache = array_map(fn ($v) => (string) ($v ?? ''), $rows);
        } catch (\Throwable $e) {
            self::$cache = [];
        }

        return self::$cache;
    }

    public static function isMaintenanceMode(): bool
    {
        return (self::all()[self::KEY_MAINTENANCE_MODE] ?? '0') === '1';
    }

    public static function maintenanceMessage(): string
    {
        $msg = trim((string) (self::all()[self::KEY_MAINTENANCE_MESSAGE] ?? ''));
        return $msg !== '' ? $msg : self::DEFAULT_MAINTENANCE_MESSAGE;
    }

    public static function isSyncFrozen(): bool
    {
        return (self::all()[self::KEY_SYNC_FROZEN] ?? '0') === '1';
    }

    public static function isRedirectEnabled(): bool
    {
        return (self::all()[self::KEY_REDIRECT_ENABLED] ?? '0') === '1'
            && self::isValidRedirectUrl(self::redirectUrl());
    }

    public static function isRedirectToggleRawOn(): bool
    {
        return (self::all()[self::KEY_REDIRECT_ENABLED] ?? '0') === '1';
    }

    public static function redirectUrl(): string
    {
        return trim((string) (self::all()[self::KEY_REDIRECT_URL] ?? ''));
    }

    public static function isValidRedirectUrl(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true);
    }

    public static function hasAnyActive(): bool
    {
        return self::isMaintenanceMode() || self::isSyncFrozen() || self::isRedirectEnabled();
    }

    /**
     * Inspect live Odoo sync lock state so Admin knows for certain whether it is safe to run a DB backup.
     *
     * @return array{running: bool, owner: ?string, until: ?string, remaining_seconds: int, safe_to_backup: bool}
     */
    public static function syncLockInfo(): array
    {
        $running = false;
        $owner = null;
        $until = null;
        $remaining = 0;

        try {
            if (Schema::hasTable('odoo_settings') && Schema::hasColumn('odoo_settings', 'sync_lock_until')) {
                $row = DB::table('odoo_settings')
                    ->select(['sync_lock_owner', 'sync_lock_until'])
                    ->first();

                if ($row && !empty($row->sync_lock_until)) {
                    $lockUntil = Carbon::parse($row->sync_lock_until);
                    if ($lockUntil->isFuture()) {
                        $running = true;
                        $owner = (string) ($row->sync_lock_owner ?? 'unknown');
                        $until = $lockUntil->format('H:i:s');
                        $remaining = max(0, (int) now()->diffInSeconds($lockUntil, false));
                    }
                }
            }
        } catch (\Throwable $e) {
            // Best-effort probe
        }

        return [
            'running' => $running,
            'owner' => $owner,
            'until' => $until,
            'remaining_seconds' => $remaining,
            'safe_to_backup' => !$running && self::isSyncFrozen(),
        ];
    }

    public static function set(string $key, string $value): void
    {
        Setting::set($key, $value);
        self::clearCache();
    }
}
