<?php

namespace Larafire\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The host app's own API tokens (Sanctum, Passport, JWT, token guards) for the management API.
 * They are tried before LaraFire's token. A host token only counts when its account may manage
 * the firewall, and only once firewall access is narrowed (Firewall permissions, FIREWALL_ADMINS
 * or FIREWALL_AUTH_MODE=permissions): otherwise every app user's token, a mobile customer's
 * included, would control the firewall.
 */
final class HostApiTokens
{
    /** Guard drivers that read a Bearer token. */
    private const TOKEN_DRIVERS = ['sanctum', 'passport', 'jwt', 'token'];

    /** Route name (after larafire.api.) => permissions, any of which allows the call. */
    private const PERMISSIONS = [
        'index' => [],
        'mcp' => [], // each MCP tool checks its own permission (McpServer)
        'status' => ['View Firewall Dashboard'],
        'settings' => ['Edit Firewall Settings'],
        'settings.show' => ['Edit Firewall Settings'],
        'settings.update' => ['Edit Firewall Settings'],
        'settings.set' => ['Edit Firewall Settings'],
        'modes' => ['Edit Firewall Settings'],
        'modes.update' => ['Edit Firewall Settings'],
        'lockdown' => ['Use Firewall Lockdown', 'Edit Firewall Settings'],
        'logs' => ['View Firewall Logs'],
        'logs.show' => ['View Firewall Logs'],
        'logs.update' => ['Manage Firewall Incidents'],
        'logs.delete' => ['Delete Firewall Logs'],
        'ips' => ['View Firewall IPs'],
        'ips.block' => ['Create Firewall IP', 'Edit Firewall IP'],
        'ips.unblock' => ['Edit Firewall IP', 'Delete Firewall IP'],
        'ips.allow' => ['Create Firewall IP', 'Edit Firewall IP'],
        'ips.unallow' => ['Edit Firewall IP', 'Delete Firewall IP'],
        'rules' => ['View Firewall Rules'],
        'rules.show' => ['View Firewall Rules'],
        'rules.store' => ['Create Firewall Rule'],
        'rules.update' => ['Edit Firewall Rule'],
        'rules.delete' => ['Delete Firewall Rule'],
        'rules.toggle' => ['Edit Firewall Rule'],
        'report.send' => ['Edit Firewall Settings'],
        'audit' => ['View Firewall Audit Log'],
    ];

    /**
     * The permissions that allow each API route, for the manual.
     *
     * @return array<string, list<string>>
     */
    public static function permissions(): array
    {
        return self::PERMISSIONS;
    }

    /**
     * Guards to try, from firewall.api.host_guards: auto (every guard with a token driver),
     * none, or a comma list of guard names.
     *
     * @return list<string>
     */
    public static function guards(): array
    {
        $setting = config('firewall.api.host_guards', 'auto');
        $setting = is_array($setting) ? $setting : array_map('trim', explode(',', (string) $setting));
        $setting = array_values(array_filter($setting, static fn ($g): bool => is_string($g) && $g !== ''));
        $configured = (array) config('auth.guards', []);

        if ($setting === [] || $setting === ['none'] || $setting === ['off'] || $setting === ['false']) {
            return [];
        }

        if ($setting !== ['auto']) {
            return array_values(array_filter($setting, static fn (string $g): bool => isset($configured[$g])));
        }

        $guards = [];

        foreach ($configured as $name => $guard) {
            if (is_array($guard) && in_array(strtolower((string) ($guard['driver'] ?? '')), self::TOKEN_DRIVERS, true)) {
                $guards[] = (string) $name;
            }
        }

        // Sanctum always serves the "sanctum" guard; keep it first, as most apps use it.
        usort($guards, static fn (string $a, string $b): int => ($b === 'sanctum') <=> ($a === 'sanctum'));

        return $guards;
    }

    /** True when firewall access is limited to chosen accounts, so host tokens are safe to accept. */
    public static function accessNarrowed(): bool
    {
        $mode = (string) config('firewall.auth.mode', 'hybrid');

        if ($mode === 'permissions') {
            return true;
        }

        if ($mode !== 'auth' && FirewallAccess::permissionsActive()) {
            return true;
        }

        return FirewallAccess::admins() !== [];
    }

    /** Host tokens are accepted: there is a token guard and access is narrowed. */
    public static function usable(): bool
    {
        return self::guards() !== [] && self::accessNarrowed();
    }

    /**
     * The account a host token belongs to, with the guard that recognised it, or null.
     *
     * @return array{0: Authenticatable, 1: string}|null
     */
    public static function resolve(Request $request): ?array
    {
        if ((string) $request->bearerToken() === '') {
            return null;
        }

        foreach (self::guards() as $guard) {
            try {
                $user = Auth::guard($guard)->user();
            } catch (\Throwable) {
                continue;
            }

            if ($user instanceof Authenticatable) {
                return [$user, $guard];
            }
        }

        return null;
    }

    /** May this account make this API call? Sanctum token abilities must include larafire (or *). */
    public static function allows(Authenticatable $user, Request $request): bool
    {
        return self::allowsRoute($user, substr((string) $request->route()?->getName(), strlen('larafire.api.')));
    }

    /**
     * May this account use the API route with this name (without "larafire.api.")? Also used for
     * MCP tools, each of which names the API route it stands for.
     */
    public static function allowsRoute(Authenticatable $user, string $route): bool
    {
        if (! self::accessNarrowed()) {
            return false;
        }

        if (method_exists($user, 'currentAccessToken') && method_exists($user, 'tokenCan')) {
            try {
                if ($user->currentAccessToken() !== null && ! $user->tokenCan('larafire')) {
                    return false;
                }
            } catch (\Throwable) {
                return false;
            }
        }

        return FirewallAccess::checkAny($user, self::PERMISSIONS[$route] ?? ['Edit Firewall Settings']);
    }
}
