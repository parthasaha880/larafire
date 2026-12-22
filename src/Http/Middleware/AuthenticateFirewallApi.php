<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Larafire\Models\FirewallSetting;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token for the management API: the token made in Settings → Management API (only its
 * SHA-256 is stored) or FIREWALL_API_TOKEN. Wrong tokens are limited per IP; good ones per token.
 */
class AuthenticateFirewallApi
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('firewall.api.enabled', true)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $ip = (string) $request->ip();
        $token = (string) $request->bearerToken();

        if (RateLimiter::tooManyAttempts('larafire.api.fail.'.sha1($ip), 10)) {
            return response()->json(['message' => 'Too many failed attempts.'], 429, ['Retry-After' => (string) RateLimiter::availableIn('larafire.api.fail.'.sha1($ip))]);
        }

        if ($token === '' || ! $this->valid($token)) {
            RateLimiter::hit('larafire.api.fail.'.sha1($ip), 300);

            return response()->json(['message' => $this->configured() ? 'Invalid API token.' : 'The API has no token yet: create one in Settings → Management API.'], 401);
        }

        $key = 'larafire.api.'.sha1($token);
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
