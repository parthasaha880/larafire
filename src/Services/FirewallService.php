<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Larafire\Services\RequestChannelResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Larafire\Events\AttackDetected;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;
use Larafire\Support\Security\IpRangeSet;
use Larafire\Support\Tenancy;

final class FirewallService
{
    public function __construct(private readonly FirewallConfig $config) {}

    public function isWhitelisted(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        $configured = $this->config->configWhitelist();

        if (in_array($ip, $configured, true) || IpRangeSet::fromList(array_filter($configured, [IpRangeSet::class, 'isRange']))->contains($ip)) {
            return true;
        }

        return $this->listed('whitelist', $ip, fn (): bool => Cache::remember("firewall.whitelist.{$ip}".Tenancy::cacheSuffix(), 60, function () use ($ip): bool {
            return FirewallIp::query()
                ->forTraffic()
                ->activeWhitelist()
                ->where('ip', $ip)
                ->exists() || $this->ranges(FirewallIp::TYPE_WHITELIST)->contains($ip);
        }));
    }

    /**
     * The CIDR ranges (203.0.113.0/24, 2001:db8::/32) in force on one list, cached for a minute.
     */
    public function ranges(string $type): IpRangeSet
    {
        static $memo = [];
        $suffix = Tenancy::cacheSuffix();
        $memoKey = $type.$suffix;

        if (isset($memo[$memoKey]) && $memo[$memoKey][0] > time()) {
            return $memo[$memoKey][1];
        }

        $entries = Cache::remember("firewall.ranges.{$type}".$suffix, 60, static function () use ($type): array {
            try {
                return FirewallIp::query()
                    ->forTraffic()
                    ->where('type', $type)
                    ->notExpired()
                    ->where('ip', 'like', '%/%')
                    ->pluck('ip')
                    ->all();
            } catch (\Throwable) {
                return [];
            }
        });

        $set = IpRangeSet::fromList((array) $entries);
        if (count($memo) > 200) {
            $memo = [];
        }
        $memo[$memoKey] = [time() + 5, $set];

        return $set;
    }

    public function isBlacklisted(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        return $this->listed('blacklist', $ip, fn (): bool => Cache::remember("firewall.blacklist.{$ip}".Tenancy::cacheSuffix(), 60, function () use ($ip): bool {
            return FirewallIp::query()
                ->forTraffic()
                ->activeBlacklist()
                ->where('ip', $ip)
                ->exists() || $this->ranges(FirewallIp::TYPE_BLACKLIST)->contains($ip);
        }));
    }

    /** @var array<string, array{0: bool, 1: float}> in-process answers: every detector asks again */
    private array $listedMemo = [];

    private function listed(string $list, string $ip, \Closure $lookup): bool
    {
        $key = $list.'|'.$ip.Tenancy::cacheSuffix();
        $hit = $this->listedMemo[$key] ?? null;

        if ($hit !== null && microtime(true) - $hit[1] < 2.0) {
            return $hit[0];
        }

        if (count($this->listedMemo) > 1000) {
            $this->listedMemo = [];
        }

        $this->listedMemo[$key] = [$answer = $lookup(), microtime(true)];

        return $answer;
    }

    public function clearIpCache(?string $ip = null): void
    {
        $this->listedMemo = [];

        if ($ip !== null) {
            Cache::forget("firewall.whitelist.{$ip}");
            Cache::forget("firewall.blacklist.{$ip}");
            Cache::forget('firewall.ranges.'.FirewallIp::TYPE_WHITELIST);
            Cache::forget('firewall.ranges.'.FirewallIp::TYPE_BLACKLIST);
            Tenancy::bump(); // the per-tenant copies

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
        $ruleId = \Larafire\Support\FirewallSchema::ready() && is_int($request->attributes->get('larafire.rule_id'))
            ? (int) $request->attributes->get('larafire.rule_id')
            : null;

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

        // What the detector found (the matching value, the limit that was crossed, …).
        $detail = $request->attributes->get('larafire.detail');
        if (is_string($detail) && $detail !== '' && is_array($input)) {
            $input['_detail'] = $detail;
        }

        // Attack payloads are often not valid UTF-8 (overlong encodings, raw bytes): JSON columns need it.
        $input = self::validUtf8($input);
        $headers = self::validUtf8($headers);

        $log = FirewallLog::query()->create([
            'ip' => $request->ip(),
            'level' => $level,
            'middleware' => $middleware,
            'channel' => $channel,
            'user_id' => $request->user()?->getAuthIdentifier(),
            'url' => self::validUtf8(substr((string) $request->fullUrl(), 0, 2048)),
            'method' => $request->method(),
            'user_agent' => self::validUtf8(substr((string) $request->userAgent(), 0, 1000)),
            'request' => config('firewall.log.store_body', true) ? $input : null,
            'headers' => $headers,
            'response_code' => $this->config->blockOptions()['code'],
            ...(FirewallLog::hasCountryColumn() ? ['country_code' => $countryCode] : []),
            ...(FirewallLog::hasFingerprintColumn() ? ['fingerprint' => CampaignAnalyzer::fingerprint($request, $middleware)] : []),
            ...($ruleId !== null ? ['rule_id' => $ruleId] : []),
            ...$payload,
        ]);

        if ($ruleId !== null && $middleware !== 'custom') {
            \Larafire\Models\FirewallRule::recordHit($ruleId); // custom rules count when they match
        }

        event(new AttackDetected($log));

        // Every attack raises its IP's risk score (and may complete a multi-stage attack).
        try {
            app(ReputationService::class)->recordAttack($request, $middleware, $level);
        } catch (\Throwable) {
            // Scoring must never break blocking.
        }

        try {
            app(AlertDispatcher::class)->attack($log);
        } catch (\Throwable) {
            // Never break the request for notification failures.
        }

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

        $this->ban($ip, $period, "Auto-blocked by {$middleware} after {$count} attempt(s)", $middleware);

        RateLimiter::clear($key);
    }

    /**
     * Put an IP on the block list for $seconds (an automatic block: auto-block, a Temporary ban
     * rule). Whitelisted IPs are never banned. Fires IpBanned and the ban alert.
     */
    public function ban(string $ip, int $seconds, string $reason, string $source = 'auto'): bool
    {
        if ($ip === '' || $this->isWhitelisted($ip)) {
            return false;
        }

        $until = now()->addSeconds(max(1, $seconds));

        \Larafire\Models\FirewallIpHistory::withSource(
            \Larafire\Models\FirewallIpHistory::SOURCE_AUTO,
            fn () => FirewallIp::query()->updateOrCreate(
                // Multi-tenant: a ban is shared by all tenants unless bans are kept per tenant.
                ['ip' => $ip, 'type' => FirewallIp::TYPE_BLACKLIST]
                    + (Tenancy::appliesTo(new FirewallIp) ? ['tenant_id' => Tenancy::isolateBans() ? Tenancy::current() : null] : []),
                [
                    'reason' => mb_substr($reason, 0, 255),
                    'blocked_until' => $until,
                    'is_manual' => false,
                ],
            ),
        );

        $this->clearIpCache($ip);

        try {
            event(new \Larafire\Events\IpBanned($ip, $reason, $until, $source));
            app(AlertDispatcher::class)->ipBanned($ip, $reason, $until);
        } catch (\Throwable) {
            // Alerts and listeners never undo a ban.
        }

        return true;
    }

    /**
     * Make a value storable as JSON: bytes that are not valid UTF-8 replaced, uploaded files described.
     */
    public static function validUtf8(mixed $value): mixed
    {
        if (is_string($value)) {
            return mb_check_encoding($value, 'UTF-8') ? $value : mb_scrub($value, 'UTF-8');
        }

        if ($value instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            return '[file '.self::validUtf8($value->getClientOriginalName()).', '.(int) $value->getSize().' bytes]';
        }

        if (is_object($value)) {
            return match (true) {
                $value instanceof \JsonSerializable => $value,
                $value instanceof \Stringable => self::validUtf8((string) $value),
                default => '['.get_class($value).']',
            };
        }

        if (is_array($value)) {
            $clean = [];
            foreach ($value as $key => $item) {
                $clean[is_string($key) ? self::validUtf8($key) : $key] = self::validUtf8($item);
            }

            return $clean;
        }

        return $value;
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
