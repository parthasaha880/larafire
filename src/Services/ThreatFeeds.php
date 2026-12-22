<?php

namespace Larafire\Services;

use Symfony\Component\HttpFoundation\IpUtils;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Larafire\Models\FirewallSetting;
use Larafire\Support\Security\IpRangeSet;
use Throwable;

/**
 * Threat intelligence: lists of known malicious IPs (FireHOL, Spamhaus, blocklist.de, …), Tor
 * exit nodes and malware domains, downloaded by `php artisan larafire:feeds` (daily from the
 * scheduler) and compiled into PHP files that OPcache keeps in memory, so a lookup costs microseconds.
 * Private and reserved ranges in a feed are skipped: they would block your own network.
 */
final class ThreatFeeds
{
    /** @var array<string, array<string, IpRangeSet>|null> loaded sets, per process */
    private array $sets = [];

    /** @var array<string, array<string, true>>|null */
    private ?array $domains = null;

    public function __construct(private readonly FirewallConfig $config) {}

    public function directory(): string
    {
        return storage_path('app/larafire/feeds');
    }

    /**
     * The configured feeds.
     *
     * @return list<array{key: string, name: string, url: string, type: string, enabled: bool}>
     */
    public function feeds(): array
    {
        $feeds = [];

        foreach ((array) ($this->config->middleware('threat')['feeds'] ?? []) as $feed) {
            if (! is_array($feed) || empty($feed['url'])) {
                continue;
            }

            $key = preg_replace('/[^a-z0-9_]+/', '_', strtolower((string) ($feed['key'] ?? md5((string) $feed['url'])))) ?: md5((string) $feed['url']);
            $feeds[] = [
                'key' => $key,
                'name' => (string) ($feed['name'] ?? $key),
                'url' => (string) $feed['url'],
                'type' => in_array($feed['type'] ?? 'ip', ['ip', 'tor', 'domain'], true) ? (string) $feed['type'] : 'ip',
                'enabled' => (bool) ($feed['enabled'] ?? true),
            ];
        }

        return $feeds;
    }

    /**
     * Whether any feed is worth downloading: the threat rule, Tor blocking or the browser check uses them.
     */
    public function needed(): bool
    {
        return $this->config->middlewareEnabled('threat')
            || (bool) ($this->config->middleware('vpn')['block_tor'] ?? false)
            || $this->config->middlewareEnabled('challenge');
    }

    /**
     * Download every enabled feed and compile it. Returns the status per feed.
     *
     * @return array<string, array{name: string, type: string, entries: int, updated_at: ?string, error: ?string}>
     */
    public function update(?callable $progress = null): array
    {
        File::ensureDirectoryExists($this->directory());
        $status = $this->status();
        $byType = ['ip' => [], 'tor' => [], 'domain' => []];

        foreach ($this->feeds() as $feed) {
            if (! $feed['enabled']) {
                continue;
            }

            try {
                $response = Http::timeout(30)->withHeaders(['User-Agent' => 'LaraFire-WAF feed updater'])->get($feed['url']);

                if (! $response->successful()) {
                    throw new \RuntimeException('HTTP '.$response->status());
                }

                $entries = $feed['type'] === 'domain' ? self::parseDomains($response->body()) : self::parseIps($response->body());

                if ($entries === []) {
                    throw new \RuntimeException('the list was empty');
                }

                File::put($this->directory().'/'.$feed['key'].'.list', implode("\n", $entries));
                $status[$feed['key']] = ['name' => $feed['name'], 'type' => $feed['type'], 'entries' => count($entries), 'updated_at' => now()->toIso8601String(), 'error' => null];
            } catch (Throwable $e) {
                $status[$feed['key']] = array_merge($status[$feed['key']] ?? ['name' => $feed['name'], 'type' => $feed['type'], 'entries' => 0, 'updated_at' => null], ['error' => $e->getMessage()]);
            }

            if ($progress !== null) {
                $progress($feed, $status[$feed['key']]);
            }
        }

        // Compile from the lists on disk, so a feed that failed today keeps yesterday's entries.
        foreach ($this->feeds() as $feed) {
            $path = $this->directory().'/'.$feed['key'].'.list';

            if ($feed['enabled'] && is_file($path)) {
                $byType[$feed['type']][$feed['key']] = array_filter(explode("\n", (string) file_get_contents($path)));
            }
        }

        $this->compile('ip', $byType['ip']);
        $this->compile('tor', $byType['tor']);
        $this->compileDomains($byType['domain']);

        FirewallSetting::putValue('threat.feeds', ['status' => $status, 'updated_at' => now()->toIso8601String()]);
        $this->sets = [];
        $this->domains = null;

        return $status;
    }

    /**
     * @return array<string, array{name: string, type: string, entries: int, updated_at: ?string, error: ?string}>
     */
    public function status(): array
    {
        $saved = FirewallSetting::getValue('threat.feeds');

        return is_array($saved['status'] ?? null) ? $saved['status'] : [];
    }

    public function lastUpdated(): ?string
    {
        $saved = FirewallSetting::getValue('threat.feeds');

        return is_string($saved['updated_at'] ?? null) ? $saved['updated_at'] : null;
    }

    /**
     * The name of the feed that lists this IP, or null.
     */
    public function ipListed(?string $ip): ?string
    {
        $data = $this->load('ip');

        if ($data === null || $ip === null) {
            return null;
        }

        foreach ($data as $key => $set) {
            if ($set->contains($ip)) {
                return $this->feedName($key);
            }
        }

        return null;
    }

    public function isTor(?string $ip): bool
    {
        foreach ($this->load('tor') ?? [] as $set) {
            if ($set->contains($ip)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The feed that lists this domain (or a parent of it), or null.
     */
    public function domainListed(?string $host): ?string
    {
        $host = strtolower(trim((string) $host, '. '));

        if ($host === '') {
            return null;
        }

        if ($this->domains === null) {
            $path = $this->directory().'/compiled-domain.php';
            $this->domains = is_file($path) ? (array) (include $path) : [];
        }

        $parts = explode('.', $host);

        while (count($parts) >= 2) {
            $candidate = implode('.', $parts);

            foreach ($this->domains as $key => $list) {
                if (isset($list[$candidate])) {
                    return $this->feedName((string) $key);
                }
            }

            array_shift($parts);
        }

        return null;
    }

    /**
     * IPs and CIDR ranges from a feed: comments and private / reserved ranges dropped.
     *
     * @return list<string>
     */
    public static function parseIps(string $body): array
    {
        $entries = [];

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            $line = trim((string) preg_replace('/[#;].*$/', '', $line));

            if ($line === '') {
                continue;
            }

            $entry = strtok($line, " \t,");

            if ($entry === false || ! IpRangeSet::isIpOrRange($entry)) {
                continue;
            }

            $address = explode('/', $entry)[0];

            // A feed listing 10.0.0.0/8 or 127.0.0.0/8 (bogons) would block your own network.
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
                || self::overlapsReserved($entry)) {
                continue;
            }

            if (str_contains($entry, '/') && (int) explode('/', $entry)[1] < (str_contains($address, ':') ? 16 : 8)) {
                continue; // absurdly large ranges are list mistakes
            }

            $entries[] = $entry;
        }

        return array_values(array_unique($entries));
    }

    /**
     * Ranges that are never public visitors: private, shared (CGNAT, Tailscale), loopback,
     * link-local, documentation and benchmark networks. PHP's filter flags miss some of them.
     */
    private const RESERVED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', 'fc00::/7', 'fe80::/10', '2001:db8::/32',
    ];

    private static function overlapsReserved(string $entry): bool
    {
        [$address, $bits] = array_pad(explode('/', $entry, 2), 2, null);

        foreach (self::RESERVED as $reserved) {
            [$base] = explode('/', $reserved);

            if (str_contains($base, ':') !== str_contains($address, ':')) {
                continue;
            }

            // The entry lies inside a reserved range, or covers one.
            if (IpUtils::checkIp($address, $reserved) || ($bits !== null && IpUtils::checkIp($base, $entry))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Domains from a hosts file or plain domain list.
     *
     * @return list<string>
     */
    public static function parseDomains(string $body): array
    {
        $domains = [];

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));

            if ($line === '') {
                continue;
            }

            $parts = preg_split('/\s+/', $line) ?: [];
            $domain = strtolower((string) end($parts));

            if (in_array($domain, ['localhost', 'localhost.localdomain', 'broadcasthost', '0.0.0.0'], true)) {
                continue;
            }

            if (preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain) === 1) {
                $domains[] = $domain;
            }
        }

        return array_values(array_unique($domains));
    }

    /**
     * @param  array<string, list<string>>  $lists
     */
    private function compile(string $type, array $lists): void
    {
        $compiled = [];

        foreach ($lists as $key => $entries) {
            $compiled[$key] = IpRangeSet::fromList($entries)->toArray();
        }

        $this->writePhp($this->directory().'/compiled-'.$type.'.php', $compiled);
    }

    /**
     * @param  array<string, list<string>>  $lists
     */
    private function compileDomains(array $lists): void
    {
        $compiled = [];

        foreach ($lists as $key => $entries) {
            $compiled[$key] = array_fill_keys($entries, true);
        }

        $this->writePhp($this->directory().'/compiled-domain.php', $compiled);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function writePhp(string $path, array $data): void
    {
        $temp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        File::put($temp, '<?php return '.var_export($data, true).';');
        File::move($temp, $path);

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }

    /**
     * @return array<string, IpRangeSet>|null
     */
    private function load(string $type): ?array
    {
        if (! array_key_exists($type, $this->sets)) {
            $path = $this->directory().'/compiled-'.$type.'.php';
            $this->sets[$type] = null;

            if (is_file($path)) {
                try {
                    $sets = [];
                    foreach ((array) (include $path) as $key => $data) {
                        $sets[(string) $key] = IpRangeSet::fromArray((array) $data);
                    }
                    $this->sets[$type] = $sets;
                } catch (Throwable) {
                    $this->sets[$type] = null;
                }
            }
        }

        $value = $this->sets[$type];

        return is_array($value) ? $value : null;
    }

    private function feedName(string $key): string
    {
        foreach ($this->feeds() as $feed) {
            if ($feed['key'] === $key) {
                return $feed['name'];
            }
        }

        return $key;
    }
}
