<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Daily request and visitor counts for the dashboard's traffic panel.
 *
 * Counted after the response is sent (Firewall::terminate), in the cache: one counter for requests,
 * one for distinct IPs, kept 10 days. Turn off with FIREWALL_TRAFFIC_STATS=false.
 */
final class TrafficStats
{
    private const KEEP_DAYS = 10;

    public function enabled(): bool
    {
        return app(FirewallConfig::class)->trafficTracking();
    }

    public function record(Request $request): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $day = now()->toDateString();
            $ttl = now()->addDays(self::KEEP_DAYS);

            $this->increment("larafire.traffic.{$day}.requests", $ttl);

            $channel = strtolower((string) $request->attributes->get('larafire.traffic_channel', ''));
            if (preg_match('/^[a-z][a-z0-9_-]{0,30}$/', $channel) === 1) {
                $this->increment("larafire.traffic.{$day}.channel.{$channel}", $ttl);
            }

            $ip = (string) $request->ip();
            // First request of this IP today: one more source.
            if ($ip !== '' && Cache::add("larafire.traffic.{$day}.ip.".sha1($ip), true, now()->endOfDay()->addHour())) {
                $this->increment("larafire.traffic.{$day}.sources", $ttl);
            }
        } catch (Throwable) {
            // Statistics must never affect a request.
        }
    }

    /**
     * @return array{requests: int, sources: int, tracking: bool}
     */
    public function forDay(?string $day = null): array
    {
        $day ??= now()->toDateString();

        try {
            return [
                'requests' => (int) Cache::get("larafire.traffic.{$day}.requests", 0),
                'sources' => (int) Cache::get("larafire.traffic.{$day}.sources", 0),
                'tracking' => $this->enabled(),
            ];
        } catch (Throwable) {
            return ['requests' => 0, 'sources' => 0, 'tracking' => $this->enabled()];
        }
    }

    /**
     * Requests per channel on a day.
     *
     * @param  list<string>  $channels
     * @return array<string, int>
     */
    public function channelRequests(array $channels, ?string $day = null): array
    {
        $day ??= now()->toDateString();
        $counts = [];

        foreach ($channels as $channel) {
            try {
                $counts[$channel] = (int) Cache::get("larafire.traffic.{$day}.channel.{$channel}", 0);
            } catch (Throwable) {
                $counts[$channel] = 0;
            }
        }

        return $counts;
    }

    /**
     * Cache::increment does not create a missing key on every store (database), so create it first.
     */
    private function increment(string $key, \DateTimeInterface $ttl): void
    {
        Cache::add($key, 0, $ttl);
        Cache::increment($key);
    }
}
