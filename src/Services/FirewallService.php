<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Larafire\Services\RequestChannelResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Larafire\Events\AttackDetected;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;
use Larafire\Notifications\AttackDetectedNotification;

final class FirewallService
{
    public function __construct(private readonly FirewallConfig $config) {}

    public function isWhitelisted(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        if (in_array($ip, $this->config->configWhitelist(), true)) {
            return true;
        }

        return Cache::remember("firewall.whitelist.{$ip}", 60, function () use ($ip): bool {
            return FirewallIp::query()
                ->activeWhitelist()
                ->where('ip', $ip)
                ->exists();
        });
    }

    public function isBlacklisted(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        return Cache::remember("firewall.blacklist.{$ip}", 60, function () use ($ip): bool {
            return FirewallIp::query()
                ->activeBlacklist()
                ->where('ip', $ip)
                ->exists();
        });
    }

    public function clearIpCache(?string $ip = null): void
    {
        if ($ip !== null) {
            Cache::forget("firewall.whitelist.{$ip}");
            Cache::forget("firewall.blacklist.{$ip}");

            return;
        }

        // Best-effort; individual keys expire quickly.
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function log(Request $request, string $middleware, string $level = 'medium', array $payload = []): FirewallLog
    {
        $max = (int) config('firewall.log.max_request_size', 2048);
        $input = $request->except(['password', 'password_confirmation', '_token']);
        $encoded = json_encode($input) ?: '';

        if (strlen($encoded) > $max) {
            $encoded = substr($encoded, 0, $max).'…';
            $input = ['_truncated' => $encoded];
        }

        $headers = null;
        if (config('firewall.log.store_headers', true)) {
            $headers = collect($request->headers->all())
                ->map(fn ($values) => is_array($values) ? implode(', ', $values) : $values)
                ->all();
        }

        $channel = $this->resolveChannel($request);

        // Country for every log (the dashboard charts it); the lookup is cached per IP for 12 hours.
        $geo = null;
        try {
            $geo = app(FirewallGeoService::class)->lookup($request->ip(), $request);
        } catch (\Throwable) {
            // Geo enrichment must never break blocking/logging.
        }
        $countryCode = is_string($geo['country_code'] ?? null) && preg_match('/^[A-Z]{2}$/', $geo['country_code']) === 1
            ? $geo['country_code']
            : null;

        if (config('firewall.log.store_body', true) && is_array($input)) {
            if ($geo !== null) {
                $input['_geo'] = [
                    'country_code' => $geo['country_code'],
                    'is_vpn' => $geo['is_vpn'],
                    'is_proxy' => $geo['is_proxy'],
                    'is_hosting' => $geo['is_hosting'],
                    'isp' => $geo['isp'],
                    'source' => $geo['source'],
                ];
            }

            $input['_channel'] = $channel;
        }

        $log = FirewallLog::query()->create([
            'ip' => $request->ip(),
            'level' => $level,
            'middleware' => $middleware,
            'channel' => $channel,
            'user_id' => $request->user()?->getAuthIdentifier(),
            'url' => substr((string) $request->fullUrl(), 0, 2048),
            'method' => $request->method(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'request' => config('firewall.log.store_body', true) ? $input : null,
            'headers' => $headers,
            'response_code' => $this->config->blockOptions()['code'],
            ...(FirewallLog::hasCountryColumn() ? ['country_code' => $countryCode] : []),
            ...$payload,
        ]);

        event(new AttackDetected($log));

        $this->maybeNotify($log);

        return $log;
    }

    public function autoBlock(Request $request, string $middleware): void
    {
        $ip = $request->ip();
        if ($ip === null || $this->isWhitelisted($ip)) {
            return;
        }

        $rule = $this->config->middleware($middleware);
        $auto = (array) ($rule['auto_block'] ?? []);
        $attempts = (int) ($auto['attempts'] ?? 0);
        $frequency = max(1, (int) ($auto['frequency'] ?? 60));
        $period = (int) ($auto['period'] ?? 1800);

        if ($attempts <= 0) {
            return;
        }

        // Fixed decay window from the first hit (RateLimiter), not a TTL that resets on every attempt.
        $key = "firewall.attempts.{$middleware}.{$ip}";
        $count = RateLimiter::hit($key, $frequency);

        if ($count < $attempts) {
            return;
        }

        \Larafire\Models\FirewallIpHistory::withSource(
            \Larafire\Models\FirewallIpHistory::SOURCE_AUTO,
            fn () => FirewallIp::query()->updateOrCreate(
                ['ip' => $ip, 'type' => FirewallIp::TYPE_BLACKLIST],
                [
                    'reason' => "Auto-blocked by {$middleware} after {$count} attempt(s)",
                    'blocked_until' => now()->addSeconds($period),
                    'is_manual' => false,
                ],
            ),
        );

        $this->clearIpCache($ip);
        RateLimiter::clear($key);
    }

    private function maybeNotify(FirewallLog $log): void
    {
        $mail = $this->config->mailNotifications();

        if (! $mail['enabled']) {
            return;
        }

        $recipients = $mail['to'];
        if ($recipients === []) {
            return;
        }

        try {
            Notification::route('mail', $recipients)
                ->notify(new AttackDetectedNotification($log));
        } catch (\Throwable) {
            // Never break the request for notification failures.
        }
    }

    private function resolveChannel(Request $request): string
    {
        try {
            return app(RequestChannelResolver::class)->detectName($request);
        } catch (\Throwable) {
            if ($request->is('api') || $request->is('api/*')) {
                return 'api';
            }

            if ($request->is('mobile') || $request->is('mobile/*')) {
                return 'mobile';
            }

            return 'web';
        }
    }
}
