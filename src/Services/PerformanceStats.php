<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * How long LaraFire's checks take per request, and how often a check failed: per day in the
 * cache, kept 10 days, from a sample of requests, recorded after the response is sent
 * (Firewall::terminate). Uses the same switch as the traffic counts.
 */
final class PerformanceStats
{
    private const KEEP_DAYS = 10;

    public function record(Request $request): void
    {
        $ns = $request->attributes->get('larafire.inspect_ns');

        // A sample of requests (1 in "sample_every"), one cache read and one write each: the
        // average and the slowest stay accurate without a cache write on every request.
        $every = max(1, (int) config('firewall.performance.sample_every', 10));

        if (! is_int($ns) || $ns < 0 || ($every > 1 && random_int(1, $every) !== 1) || ! app(TrafficStats::class)->enabled()) {
            return;
        }

        try {
            $key = 'larafire.perf.'.now()->toDateString();
            $us = (int) round($ns / 1000);
            $kb = (int) round(((int) $request->attributes->get('larafire.inspect_memory', 0)) / 1024);
            $day = (array) Cache::get($key, []);

            Cache::put($key, [
                'n' => (int) ($day['n'] ?? 0) + 1,
                'us' => (int) ($day['us'] ?? 0) + $us,
                'kb' => (int) ($day['kb'] ?? 0) + $kb,
                'max' => max((int) ($day['max'] ?? 0), $us),
            ], now()->addDays(self::KEEP_DAYS));
        } catch (Throwable) {
            // Statistics must never affect a request.
        }
    }

    public function failure(string $check): void
    {
        try {
            $day = now()->toDateString();
            $ttl = now()->addDays(self::KEEP_DAYS);
            $this->add("larafire.perf.{$day}.failures", 1, $ttl);
            Cache::put('larafire.perf.last_failure', ['check' => $check, 'at' => time()], $ttl);
        } catch (Throwable) {
            // Best effort.
        }
    }

    /**
     * @return array{samples: int, avg_ms: float, max_ms: float, avg_kb: int, failures: int, last_failure: ?array{check: string, at: int}}
     */
    public function forDay(?string $day = null): array
    {
        $day ??= now()->toDateString();

        try {
            $stats = (array) Cache::get('larafire.perf.'.$day, []);
            $n = (int) ($stats['n'] ?? 0);
            $last = Cache::get('larafire.perf.last_failure');

            return [
                'samples' => $n,
                'avg_ms' => $n > 0 ? round(((int) ($stats['us'] ?? 0)) / $n / 1000, 2) : 0.0,
                'max_ms' => round(((int) ($stats['max'] ?? 0)) / 1000, 2),
                'avg_kb' => $n > 0 ? (int) round(((int) ($stats['kb'] ?? 0)) / $n) : 0,
                'failures' => (int) Cache::get("larafire.perf.{$day}.failures", 0),
                'last_failure' => is_array($last) ? $last : null,
            ];
        } catch (Throwable) {
            return ['samples' => 0, 'avg_ms' => 0.0, 'max_ms' => 0.0, 'avg_kb' => 0, 'failures' => 0, 'last_failure' => null];
        }
    }

    /**
     * Average check time per day, oldest first.
     *
     * @return list<array{day: string, avg_ms: float, samples: int}>
     */
    public function lastDays(int $days = 7): array
    {
        $rows = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $stats = $this->forDay($day);
            $rows[] = ['day' => $day, 'avg_ms' => $stats['avg_ms'], 'samples' => $stats['samples']];
        }

        return $rows;
    }

    /** Cache::increment does not create a missing key on every store, so create it first. */
    private function add(string $key, int $by, \DateTimeInterface $ttl): void
    {
        if ($by <= 0) {
            return;
        }

        Cache::add($key, 0, $ttl);
        Cache::increment($key, $by);
    }
}
