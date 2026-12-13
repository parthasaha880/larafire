<?php

namespace Larafire\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

final class FirewallAccess
{
    private static bool $inGate = false;

    /**
     * LaraFire's Gate::before hook. check() asks $user->can(), which runs every Gate::before
     * again, this one included: without the guard a user who lacks the permission recursed
     * until PHP ran out of memory. On re-entry return null so Spatie / the host decide.
     */
    public static function gateBefore(mixed $user, string $ability): ?bool
    {
        if (self::$inGate || ! str_contains($ability, 'Firewall') || ! $user instanceof Authenticatable) {
            return null;
        }

        self::$inGate = true;

        try {
            return self::check($user, $ability);
        } finally {
            self::$inGate = false;
        }
    }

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
            return self::allowedWithoutPermissions($user);
        }

        $canUseGate = method_exists($user, 'can');

        if ($mode === 'permissions') {
            return $canUseGate ? self::gateAllows($user, $permission) : false;
        }

        // hybrid
        if (! self::permissionsActive()) {
            return self::allowedWithoutPermissions($user);
        }

        return self::gateAllows($user, $permission);
    }

    /**
     * With no permission system in play, firewall.auth.admins (emails or user IDs) narrows the
     * admin down from "any signed-in user". Empty keeps the old behaviour.
     */
    public static function allowedWithoutPermissions(Authenticatable $user): bool
    {
        $admins = self::admins();

        if ($admins === []) {
            return true;
        }

        $id = strtolower((string) $user->getAuthIdentifier());
        $email = strtolower(trim((string) ($user->email ?? '')));

        return in_array($id, $admins, true) || ($email !== '' && in_array($email, $admins, true));
    }

    /**
     * @return list<string>
     */
    public static function admins(): array
    {
        $admins = config('firewall.auth.admins', []);

        if (is_string($admins)) {
            $admins = explode(',', $admins);
        }

        return array_values(array_filter(array_map(
            static fn ($value): string => strtolower(trim((string) $value)),
            (array) $admins
        ), static fn (string $value): bool => $value !== ''));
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
            return self::allowedWithoutPermissions($user);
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
