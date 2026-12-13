<?php

namespace Larafire\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps a Foundation host's sidebar and Roles & Permissions screen showing LaraFire even when
 * larafire:install could not finish the job (older LaraFire versions wrote the sidebar parent
 * where Foundation 3.x never looks, and seeded permissions before Firewall was enabled).
 * Both fixes are idempotent and cheap: the sidebar one is an in-memory config change, the
 * permission one runs once per LaraFire version.
 */
final class FoundationIntegration
{
    private const SYNC_KEY = 'larafire.foundation.permissions_synced.';

    public static function boot(): void
    {
        if (! class_exists(\Mrj\Foundation\Support\SidebarMenu::class)) {
            return;
        }

        self::ensureSidebarGroup();

        // Web requests only: console runs (composer scripts, deploys) may have no database yet,
        // and larafire:install seeds through the host's own seeder anyway.
        if (! app()->runningInConsole()) {
            self::ensurePermissions();
        }
    }

    /**
     * Foundation 3.x renders only the parents listed in config('sidebar.groups').
     */
    public static function ensureSidebarGroup(): void
    {
        $groups = config('sidebar.groups');

        if (! is_array($groups) || isset($groups['firewall']) || empty(config('firewall.menu'))) {
            return;
        }

        $legacy = config('sidebar.firewall');

        config(['sidebar.groups.firewall' => [
            'label' => is_array($legacy) && isset($legacy['label']) ? $legacy['label'] : SidebarConfigPatcher::LABEL,
            'icon' => is_array($legacy) && isset($legacy['icon']) ? $legacy['icon'] : SidebarConfigPatcher::ICON,
        ]]);
    }

    /**
     * Foundation's Roles & Permissions screen lists what is in the permissions table, so add any
     * Firewall permission that is missing, the way RolePermissionPermissionsSeeder would.
     */
    public static function ensurePermissions(): void
    {
        $key = self::SYNC_KEY.LarafireVersion::current();

        try {
            if (Cache::get($key) === true || ! class_exists(\Spatie\Permission\Models\Permission::class)) {
                return;
            }

            if (! LegacyFirewallModule::isBridge()) {
                return;
            }

            $table = (string) config('permission.table_names.permissions', 'permissions');

            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'module_name')) {
                Cache::forever($key, true);

                return;
            }

            $guard = (string) (config('foundation.guards.web') ?: config('auth.defaults.guard', 'web'));
            $existing = DB::table($table)->where('guard_name', $guard)->pluck('name')->all();
            $added = 0;

            foreach (self::permissions() as $row) {
                if (in_array($row['name'], $existing, true)) {
                    continue;
                }

                \Spatie\Permission\Models\Permission::query()->create([
                    'name' => $row['name'],
                    'guard_name' => $guard,
                    'module_name' => $row['module_name'] ?? 'Firewall',
                ]);
                $added++;
            }

            if ($added > 0) {
                app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
                FirewallAccess::forgetPermissionsCache();
            }

            Cache::forever($key, true);
        } catch (\Throwable) {
            // Never break a page over this; the next request tries again.
        }
    }

    /**
     * @return list<array{module_name?: string, name: string}>
     */
    private static function permissions(): array
    {
        $rows = require dirname(__DIR__, 2).'/config/permissions.php';

        return array_values(array_filter((array) $rows, static fn ($row) => is_array($row) && isset($row['name'])));
    }
}
