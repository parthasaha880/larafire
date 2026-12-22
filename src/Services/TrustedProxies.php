<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Larafire\Models\FirewallSetting;
use Larafire\Support\Security\IpRangeSet;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Throwable;

/**
 * Which visitor IP LaraFire (and the app) sees behind a reverse proxy, load balancer or CDN.
 *
 * Modes (Settings → Reliability & retention, or FIREWALL_TRUSTED_PROXIES):
 *  - app        leave it to the app's own trustProxies() (default, nothing changes)
 *  - list       trust only the listed proxies (IPs or CIDR ranges)
 *  - cloudflare trust Cloudflare's published ranges and read CF-Connecting-IP
 *  - all        trust whoever connects directly (only when the app is reachable solely through the proxy)
 *
 * A forwarded header is only believed when the direct peer (REMOTE_ADDR) is a trusted proxy, so
 * a visitor cannot pick their own IP by sending X-Forwarded-For.
 */
final class TrustedProxies
{
    public const MODES = ['app', 'list', 'cloudflare', 'all'];

    public const HEADERS = ['x-forwarded-for', 'x-real-ip', 'true-client-ip', 'cf-connecting-ip'];

    /** Cloudflare's published ranges (https://www.cloudflare.com/ips/). */
    public const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    private const FORWARDED = SymfonyRequest::HEADER_X_FORWARDED_FOR | SymfonyRequest::HEADER_X_FORWARDED_HOST
        | SymfonyRequest::HEADER_X_FORWARDED_PORT | SymfonyRequest::HEADER_X_FORWARDED_PROTO;

    /** @var array{mode: string, proxies: list<string>, header: string}|null */
    private ?array $memo = null;

    private ?string $memoVersion = null;

    /**
     * The saved choice, else FIREWALL_TRUSTED_PROXIES ("", "*", "cloudflare" or a list).
     *
     * @return array{mode: string, proxies: list<string>, header: string}
     */
    public function settings(): array
    {
        $version = null;
        try {
            $version = FirewallSetting::version();
        } catch (Throwable) {
            // Not migrated yet.
        }

        if ($this->memo !== null && $this->memoVersion === $version) {
            return $this->memo;
        }

        $stored = null;
        try {
            $stored = FirewallSetting::getValue('proxies');
        } catch (Throwable) {
            // Settings table missing.
        }

        if (is_array($stored) && in_array($stored['mode'] ?? null, self::MODES, true)) {
            $settings = [
                'mode' => (string) $stored['mode'],
                'proxies' => self::parse($stored['proxies'] ?? []),
                'header' => in_array($stored['header'] ?? null, self::HEADERS, true) ? (string) $stored['header'] : 'x-forwarded-for',
            ];
        } else {
            $env = trim((string) config('firewall.proxies.trusted', ''));
            $header = strtolower((string) config('firewall.proxies.header', 'x-forwarded-for'));
            $settings = [
                'mode' => match (true) {
                    $env === '' => 'app',
                    $env === '*' || $env === '**' => 'all',
                    strtolower($env) === 'cloudflare' => 'cloudflare',
                    default => 'list',
                },
                'proxies' => in_array($env, ['', '*', '**'], true) || strtolower($env) === 'cloudflare' ? [] : self::parse($env),
                'header' => in_array($header, self::HEADERS, true) ? $header : 'x-forwarded-for',
            ];
        }

        $this->memoVersion = $version;

        return $this->memo = $settings;
    }

    /**
     * Point the request at the real visitor IP. Safe to call more than once.
     */
    public function apply(Request $request): void
    {
        $settings = $this->settings();

        if ($settings['mode'] === 'app') {
            return;
        }

        $remote = (string) $request->server->get('REMOTE_ADDR', '');
        if ($remote === '') {
            return;
        }

        [$trusted, $header] = match ($settings['mode']) {
            'cloudflare' => [IpRangeSet::fromList(self::CLOUDFLARE)->contains($remote), 'cf-connecting-ip'],
            'all' => [true, $settings['header']],
            default => [IpRangeSet::fromList($settings['proxies'])->contains($remote), $settings['header']],
        };

        if (! $trusted) {
            return; // the direct peer is not our proxy: believe no forwarded header
        }

        if ($header !== 'x-forwarded-for') {
            // One-value headers (CF-Connecting-IP, X-Real-IP, True-Client-IP): use them as the
            // forwarded IP, only when they hold a valid address.
            $ip = trim((string) $request->headers->get($header, ''));
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return;
            }

            $request->headers->set('X-Forwarded-For', $ip);
        }

        // List mode with X-Forwarded-For: every listed proxy in the chain (CDN → load balancer)
        // is skipped, so the visitor is the first address none of them owns.
        $chain = $settings['mode'] === 'list' && $header === 'x-forwarded-for'
            ? array_values(array_unique([$remote, ...$settings['proxies']]))
            : [$remote];

        SymfonyRequest::setTrustedProxies($chain, self::FORWARDED);
    }

    /**
     * What the current request looks like, for the Settings page.
     *
     * @return array{remote: string, ip: string, forwarded: array<string, string>, untrusted_proxy: bool}
     */
    public function diagnose(Request $request): array
    {
        $forwarded = [];
        foreach (['X-Forwarded-For', 'X-Real-IP', 'CF-Connecting-IP', 'True-Client-IP', 'Forwarded'] as $name) {
            $value = (string) $request->headers->get($name, '');
            if ($value !== '') {
                $forwarded[$name] = mb_substr($value, 0, 200);
            }
        }

        $remote = (string) $request->server->get('REMOTE_ADDR', '');
        $ip = (string) $request->ip();

        return [
            'remote' => $remote,
            'ip' => $ip,
            'forwarded' => $forwarded,
            // A proxy adds forwarded headers, yet LaraFire still sees the proxy's own address.
            'untrusted_proxy' => $forwarded !== [] && $ip === $remote,
        ];
    }

    /**
     * @return list<string> valid IPs and CIDR ranges
     */
    public static function parse(mixed $value): array
    {
        $items = is_array($value) ? $value : preg_split('/[\s,]+/', (string) $value);

        return array_values(array_unique(array_filter(
            array_map(static fn ($v): string => trim((string) $v), (array) $items),
            static fn (string $v): bool => $v !== '' && IpRangeSet::isIpOrRange($v),
        )));
    }
}
