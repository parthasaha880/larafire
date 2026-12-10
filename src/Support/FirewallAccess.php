<?php

namespace Larafire\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

final class FirewallAccess
{
    /**
     * Hybrid access:
     * - No Spatie / permissions not seeded → any authenticated user
     * - Spatie present and Firewall permissions exist → enforce those permissions
     *
     * Prefer Gate/$user->can() so Foundation Super Admin (Gate::before) works.
     */
    public static function check(?Authenticatable $user, string $permission): bool
    {
        if ($user === null) {
            return false;
        }

        $mode = (string) config('firewall.auth.mode', 'hybrid');

        if ($mode === 'auth') {
            return true;
        }

        $canUseGate = method_exists($user, 'can');

        if ($mode === 'permissions') {
            return $canUseGate ? self::gateAllows($user, $permission) : false;
        }

        // hybrid
        if (! self::permissionsActive()) {
            return true;
        }

        return self::gateAllows($user, $permission);
    }

    /**
     * Always prefer Authorizable::can() so Laravel Gate (and Foundation Gate::before) runs.
     * Only fall back to Spatie helpers when can() is unavailable.
     */
    private static function gateAllows(Authenticatable $user, string $permission): bool
    {
        try {
            if (method_exists($user, 'can')) {
                return (bool) $user->can($permission);
            }

            if (method_exists($user, 'checkPermissionTo')) {
                return (bool) $user->checkPermissionTo($permission);
            }

            if (method_exists($user, 'hasPermissionTo')) {
                return (bool) $user->hasPermissionTo($permission);
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }

    /**
     * @param  list<string>  $permissions
     */
    public static function checkAny(?Authenticatable $user, array $permissions): bool
    {
        if ($user === null) {
            return false;
        }

        if ($permissions === []) {
            return true;
        }

        if (! self::permissionsActive() && (string) config('firewall.auth.mode', 'hybrid') !== 'permissions') {
            return true;
        }

        try {
            if (method_exists($user, 'canAny')) {
                return (bool) $user->canAny($permissions);
            }
        } catch (\Throwable) {
            // fall through to per-permission checks
        }

        foreach ($permissions as $permission) {
            if (self::check($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    public static function permissionsActive(): bool
    {
        $forced = config('firewall.auth.permissions_enabled');

        if ($forced === true) {
            return true;
        }

        if ($forced === false) {
            return false;
        }

        return Cache::remember('larafire.permissions_active', 60, function (): bool {
            if (! class_exists(\Spatie\Permission\Models\Permission::class)) {
                return false;
            }

            try {
                if (! Schema::hasTable(config('permission.table_names.permissions', 'permissions'))) {
                    return false;
                }

                $names = self::permissionNames();

                return \Spatie\Permission\Models\Permission::query()
                    ->whereIn('name', $names)
                    ->exists();
            } catch (\Throwable) {
                return false;
            }
        });
    }

    public static function forgetPermissionsCache(): void
    {
        Cache::forget('larafire.permissions_active');
    }

    /**
     * @return list<string>
     */
    public static function permissionNames(): array
    {
        $fromConfig = config('firewall.permissions');

        if (is_array($fromConfig) && $fromConfig !== []) {
            return array_values(array_filter(array_map(
                static fn ($row) => is_array($row) ? ($row['name'] ?? null) : null,
                $fromConfig
            )));
        }

        $file = __DIR__.'/../../config/permissions.php';

        if (! is_file($file)) {
            return [];
        }

        /** @var list<array{name?: string}> $rows */
        $rows = require $file;

        return array_values(array_filter(array_map(
            static fn ($row) => is_array($row) ? ($row['name'] ?? null) : null,
            $rows
        )));
    }
}
