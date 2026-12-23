<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Larafire\Models\FirewallSetting;
use Larafire\Support\HostApiTokens;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token for the management API. The host app's own API token (Sanctum, Passport, JWT) is
 * tried first: it works when its account may manage the firewall (see HostApiTokens). Otherwise
 * the token made in Settings → Management API (only its SHA-256 is stored) or FIREWALL_API_TOKEN.
 * Wrong tokens are limited per IP; good ones per token.
 */
class AuthenticateFirewallApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $this->check($request, $next);

        // Monitor refused MCP connections (Settings → MCP server shows them).
        if ($response->getStatusCode() >= 400 && ! $request->attributes->get('larafire.api') && $request->routeIs('larafire.api.mcp')) {
            rescue(fn () => \Larafire\Mcp\McpMonitor::refused($request, $response->getStatusCode(), (string) (json_decode((string) $response->getContent(), true)['message'] ?? '')), null, false);
        }

        return $response;
    }

    private function check(Request $request, Closure $next): Response
    {
        if (! config('firewall.api.enabled', true)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        // Always answer in JSON, validation errors included, whatever Accept the caller sent.
        $request->headers->set('Accept', 'application/json');

        $ip = (string) $request->ip();
        $token = (string) $request->bearerToken();

        if (RateLimiter::tooManyAttempts('larafire.api.fail.'.sha1($ip), 10)) {
            return response()->json(['message' => 'Too many failed attempts.'], 429, ['Retry-After' => (string) RateLimiter::availableIn('larafire.api.fail.'.sha1($ip))]);
        }

        $host = $token !== '' ? HostApiTokens::resolve($request) : null;
        $denied = false;

        if ($host !== null) {
            [$user, $guard] = $host;

            if (HostApiTokens::allows($user, $request)) {
                // The audit log then names this account, as it does for the admin pages.
                Auth::shouldUse($guard);
                $request->attributes->set('larafire.api_user', $user->getAuthIdentifier());
                $key = 'larafire.api.user.'.sha1($guard.'|'.$user->getAuthIdentifier());
            } else {
                $denied = true;
            }
        }

        if (! isset($key) && $token !== '' && $this->valid($token)) {
            $key = 'larafire.api.'.sha1($token);
        }

        if (! isset($key)) {
            if ($denied) {
                return response()->json(['message' => HostApiTokens::accessNarrowed()
                    ? 'This account may not use this part of the firewall API.'
                    : 'App tokens work once firewall access is limited (Firewall permissions or FIREWALL_ADMINS). Use the LaraFire token from Settings → Management API.'], 403);
            }

            RateLimiter::hit('larafire.api.fail.'.sha1($ip), 300);

            return response()->json(['message' => $this->configured() || HostApiTokens::usable() ? 'Invalid API token.' : 'The API has no token yet: create one in Settings → Management API.'], 401);
        }

        $limit = max(1, (int) config('firewall.api.rate_limit', 60));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return response()->json(['message' => 'Rate limit reached.'], 429, ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }

        RateLimiter::hit($key, 60);
        $request->attributes->set('larafire.api', true);

        return $next($request);
    }

    private function valid(string $token): bool
    {
        $stored = FirewallSetting::getValue('api');
        $hash = is_array($stored) ? (string) ($stored['token_hash'] ?? '') : '';

        if ($hash !== '' && hash_equals($hash, hash('sha256', $token))) {
            return true;
        }

        $plain = (string) config('firewall.api.token', '');

        return $plain !== '' && hash_equals($plain, $token);
    }

    private function configured(): bool
    {
        $stored = FirewallSetting::getValue('api');

        return (is_array($stored) && ! empty($stored['token_hash'])) || (string) config('firewall.api.token', '') !== '';
    }
}
