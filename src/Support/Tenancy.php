<?php

namespace Larafire\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-tenant support (config firewall.tenancy, off by default).
 *
 * The current tenant comes from the resolver: "auto" (stancl/tenancy's tenant(), Spatie
 * multitenancy's Tenant::current()), "host" (the request host), "header" (a header your proxy sets),
 * a class with resolve(Request): ?string, or Tenancy::resolveUsing(fn (Request $r) => …).
 *
 * With a tenant: rules and IP list entries are the shared ones (tenant_id null) plus the tenant's
 * own; logs and audit entries are only the tenant's; new rows get the tenant's id. Without one
 * (the central admin, console, queue) everything is visible. Settings stay shared, so only the
 * central admin changes them.
 */
final class Tenancy
{
    private static ?Closure $resolver = null;

    /** @var \WeakMap<Request, array{0: ?string}>|null each request's tenant (ids of freed objects get reused) */
    private static ?\WeakMap $memo = null;

    /** @var array<string, bool> */
    private static array $columns = [];

    private static ?array $generation = null;

    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
        self::$memo = null;
    }

    public static function enabled(): bool
    {
        return (bool) config('firewall.tenancy.enabled', false);
    }

    /**
     * The current tenant's id, or null (central, or tenancy off).
     */
    public static function current(): ?string
    {
        if (! self::enabled()) {
            return null;
        }

        $request = app()->bound('request') ? app('request') : null;
        $request = $request instanceof Request ? $request : null;
        self::$memo ??= new \WeakMap;

        if ($request !== null && isset(self::$memo[$request])) {
            return self::$memo[$request][0];
        }

        try {
            $tenant = self::resolve($request);
        } catch (\Throwable) {
            $tenant = null;
        }

        $tenant = $tenant !== null && $tenant !== '' ? mb_substr((string) $tenant, 0, 100) : null;

        if ($request !== null) {
            self::$memo[$request] = [$tenant];
        }

        return $tenant;
    }

    /** Forget the remembered tenant (tests; long-running workers switching tenants). */
    public static function flush(): void
    {
        self::$memo = null;
        self::$generation = null;
    }

    /**
     * Whether tenancy applies to a model's table: switched on and the column migrated.
     */
    public static function appliesTo(Model|string $model): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $table = $model instanceof Model ? $model->getTable() : $model;

        if (! array_key_exists($table, self::$columns)) {
            try {
                self::$columns[$table] = (bool) Cache::remember('larafire.tenancy.column.'.$table, now()->addMinutes(10), static fn (): bool => Schema::hasColumn($table, 'tenant_id'));
            } catch (\Throwable) {
                self::$columns[$table] = false;
            }
        }

        return self::$columns[$table];
    }

    public static function isolateBans(): bool
    {
        return (bool) config('firewall.tenancy.isolate_bans', false);
    }

    /**
     * Appended to cache keys of per-tenant lookups ('' with tenancy off). Bumping the generation
     * clears every tenant's copy at once.
     */
    public static function cacheSuffix(): string
    {
        if (! self::enabled()) {
            return '';
        }

        $tenant = self::current();

        if (self::$generation === null || self::$generation[1] < microtime(true)) {
            self::$generation = [(int) Cache::get('larafire.tenancy.generation', 0), microtime(true) + 2.0];
        }

        // Traffic without a tenant gets the shared rows only: its own key, never the tenancy-off one.
        return '.t'.self::$generation[0].'.'.($tenant === null ? 'central' : substr(sha1($tenant), 0, 16));
    }

    public static function bump(): void
    {
        if (! self::enabled()) {
            return;
        }

        try {
            Cache::forever('larafire.tenancy.generation', (int) Cache::get('larafire.tenancy.generation', 0) + 1);
        } catch (\Throwable) {
            // per-tenant keys expire on their own
        }

        self::$generation = null;
    }

    /**
     * Whether the current admin may change a row: the central admin any, a tenant only its own.
     */
    public static function canChange(?Model $model): bool
    {
        $tenant = self::current();

        if ($tenant === null || $model === null || ! self::appliesTo($model)) {
            return true;
        }

        return (string) $model->getAttribute('tenant_id') === $tenant;
    }

    /**
     * Shared settings (Settings, Core Rule Set, lockdown, backup) are for the central admin only.
     */
    public static function abortUnlessCentral(): void
    {
        abort_if(self::current() !== null, 403, 'Firewall settings are shared by all tenants: change them from the central admin.');
    }

    private static function resolve(?Request $request): ?string
    {
        if (self::$resolver !== null) {
            return self::stringify((self::$resolver)($request));
        }

        $resolver = (string) config('firewall.tenancy.resolver', 'auto');

        return match ($resolver) {
            'auto' => self::auto(),
            'host' => $request ? strtolower($request->getHost()) : null,
            'header' => $request ? $request->headers->get((string) config('firewall.tenancy.header', 'X-Tenant')) : null,
            default => class_exists($resolver) ? self::stringify(app($resolver)->resolve($request)) : null,
        };
    }

    private static function auto(): ?string
    {
        // stancl/tenancy
        if (function_exists('tenant') && function_exists('tenancy')) {
            $tenant = tenant();
            if ($tenant !== null) {
                return self::stringify($tenant);
            }
        }

        // spatie/laravel-multitenancy
        foreach (['Spatie\\Multitenancy\\Models\\Tenant'] as $class) {
            if (class_exists($class) && method_exists($class, 'current')) {
                $tenant = $class::current();
                if ($tenant !== null) {
                    return self::stringify($tenant);
                }
            }
        }

        return null;
    }

    private static function stringify(mixed $tenant): ?string
    {
        if ($tenant instanceof Model) {
            return (string) $tenant->getKey();
        }

        if (is_object($tenant) && method_exists($tenant, 'getTenantKey')) {
            return (string) $tenant->getTenantKey();
        }

        return is_scalar($tenant) && (string) $tenant !== '' ? (string) $tenant : null;
    }
}
