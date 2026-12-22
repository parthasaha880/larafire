<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Behavioural analysis after each response: an IP that keeps hitting missing pages (scanning),
 * forbidden pages (probing), server errors (fuzzing) or very slow requests (resource exhaustion)
 * behaves unlike a visitor, even when no single request matched a signature.
 */
final class BehaviorMonitor
{
    public function __construct(
        private readonly FirewallConfig $config,
        private readonly FirewallService $firewall,
    ) {}

    public function observe(Request $request, Response $response): void
    {
        // Once per request: the global observer and the Firewall middleware both report it.
        if ($request->attributes->get('larafire.behavior_seen') === true) {
            return;
        }
        $request->attributes->set('larafire.behavior_seen', true);

        if (! $this->config->middlewareEnabled('behavior') || $request->attributes->get('larafire.blocked') === true) {
            return;
        }

        $ip = $request->ip();

        if ($ip === null || $this->firewall->isWhitelisted($ip)) {
            return;
        }

        $settings = $this->config->middleware('behavior');
        $status = $response->getStatusCode();

        $kind = match (true) {
            $status === 404 => 'not_found',
            $status === 401 || $status === 403 => 'forbidden',
            $status >= 500 => 'errors',
            default => null,
        };

        if ($kind !== null) {
            $this->count($request, $ip, $kind, (array) ($settings[$kind] ?? []), match ($kind) {
                'not_found' => 'Scanning: :count missing pages in :window s',
                'forbidden' => 'Probing: :count forbidden pages in :window s',
                default => 'Fuzzing: :count server errors in :window s',
            });
        }

        $slow = (array) ($settings['slow'] ?? []);
        $started = $request->server('REQUEST_TIME_FLOAT');
        $seconds = is_numeric($started) ? microtime(true) - (float) $started : 0.0;

        if (($slow['seconds'] ?? 0) > 0 && $seconds >= (float) $slow['seconds']) {
            $this->count($request, $ip, 'slow', $slow, 'Slow requests: :count over '.(int) $slow['seconds'].' s in :window s');
        }
    }

    /**
     * @param  array<string, mixed>  $limits
     */
    private function count(Request $request, string $ip, string $kind, array $limits, string $message): void
    {
        $limit = (int) ($limits['limit'] ?? 0);
        $window = max(10, (int) ($limits['window'] ?? 300));

        if ($limit <= 0) {
            return;
        }

        $key = "firewall.behavior.{$kind}.{$ip}";
        $count = RateLimiter::hit($key, $window);

        if ($count < $limit) {
            return;
        }

        RateLimiter::clear($key);

        $request->attributes->set('larafire.detail', strtr($message, [':count' => (string) $count, ':window' => (string) $window]));

        if (($this->config->middleware('behavior')['mode'] ?? 'block') === 'monitor') {
            $this->firewall->log($request, 'behavior', 'monitor');

            return;
        }

        $this->firewall->log($request, 'behavior', 'medium');
        $this->firewall->autoBlock($request, 'behavior');
    }
}
