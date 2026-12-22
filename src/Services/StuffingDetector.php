<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Credential stuffing and account enumeration: one IP trying many different accounts (failed
 * sign-ins), or asking password resets, OTP codes or sign-ups for many different emails or phone
 * numbers. Counts distinct accounts, not attempts, so a user mistyping their own password is fine.
 */
final class StuffingDetector
{
    public function __construct(
        private readonly FirewallConfig $config,
        private readonly FirewallService $firewall,
    ) {}

    /**
     * A failed sign-in for these credentials.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function failedLogin(Request $request, array $credentials): bool
    {
        $identifier = $this->identifierFrom($credentials);
        $settings = $this->config->middleware('stuffing');

        return $identifier !== null
            && $this->track($request, 'login', $identifier, (int) ($settings['max_accounts'] ?? 5), 'Sign-in tried for :count different accounts in :window s');
    }

    /**
     * A reset / OTP / sign-up request (the paths in the stuffing rule).
     */
    public function identifierRequest(Request $request): bool
    {
        $identifier = $this->identifierFrom($request->all());
        $settings = $this->config->middleware('stuffing');

        return $identifier !== null
            && $this->track($request, 'identifier', $identifier, (int) ($settings['max_identifiers'] ?? 5), 'Reset, code or sign-up asked for :count different accounts in :window s');
    }

    private function track(Request $request, string $kind, string $identifier, int $max, string $message): bool
    {
        $ip = $request->ip();

        if ($ip === null || $max <= 0 || ! $this->config->middlewareEnabled('stuffing') || $this->firewall->isWhitelisted($ip)) {
            return false;
        }

        $window = max(60, (int) ($this->config->middleware('stuffing')['window'] ?? 600));
        $key = "firewall.stuffing.{$kind}.{$ip}";
        $seen = (array) Cache::get($key, []);
        $now = time();

        // Distinct accounts within the window.
        $seen = array_filter($seen, static fn ($at): bool => is_int($at) && $at > $now - $window);
        $seen[hash('sha256', strtolower($identifier))] = $now;
        Cache::put($key, $seen, $window);

        if (count($seen) <= $max) {
            return false;
        }

        Cache::forget($key);
        $request->attributes->set('larafire.detail', strtr($message, [':count' => (string) count($seen), ':window' => (string) $window]));

        $monitor = ($this->config->middleware('stuffing')['mode'] ?? 'block') === 'monitor';
        $this->firewall->log($request, 'stuffing', $monitor ? 'monitor' : 'high');
        $request->attributes->remove('larafire.detail'); // not carried into later logs of this request

        if ($monitor) {
            return false;
        }

        $this->firewall->autoBlock($request, 'stuffing');

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function identifierFrom(array $data): ?string
    {
        foreach (['email', 'username', 'login', 'phone', 'mobile', 'user', 'name', 'identifier', 'account'] as $field) {
            $value = $data[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
