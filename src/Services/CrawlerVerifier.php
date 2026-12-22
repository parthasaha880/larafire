<?php

namespace Larafire\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Tells real search-engine crawlers from bots that only borrow their name: the IP's reverse DNS
 * must end in the engine's domain and resolve back to the same IP (the check Google and Bing
 * document). Results are cached for a day per IP.
 */
final class CrawlerVerifier
{
    /** User-agent token → domains its reverse DNS must end with. */
    public const CRAWLERS = [
        'googlebot' => ['googlebot.com', 'google.com', 'googleusercontent.com'],
        'google-inspectiontool' => ['googlebot.com', 'google.com'],
        'adsbot-google' => ['googlebot.com', 'google.com'],
        'mediapartners-google' => ['googlebot.com', 'google.com'],
        'bingbot' => ['search.msn.com'],
        'msnbot' => ['search.msn.com'],
        'bingpreview' => ['search.msn.com'],
        'yandex' => ['yandex.ru', 'yandex.net', 'yandex.com'],
        'baiduspider' => ['baidu.com', 'baidu.jp'],
        'applebot' => ['applebot.apple.com'],
        'slurp' => ['crawl.yahoo.net'],
        'petalbot' => ['petalsearch.com'],
        'seznambot' => ['seznam.cz'],
    ];

    /**
     * The crawler a user agent claims to be, or null.
     */
    public static function claimed(string $userAgent): ?string
    {
        $ua = strtolower($userAgent);

        foreach (array_keys(self::CRAWLERS) as $token) {
            if (str_contains($ua, $token)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * true: a real crawler. false: the user agent lies. null: it claims no known crawler.
     */
    public function verify(?string $ip, string $userAgent): ?bool
    {
        $crawler = self::claimed($userAgent);

        if ($crawler === null || $ip === null || $ip === '') {
            return null;
        }

        return (bool) Cache::remember('firewall.crawler.'.md5($crawler.'|'.$ip), now()->addDay(), function () use ($ip, $crawler): bool {
            $host = @gethostbyaddr($ip);

            if (! is_string($host) || $host === '' || $host === $ip) {
                return false;
            }

            $host = strtolower(rtrim($host, '.'));
            $matches = false;

            foreach (self::CRAWLERS[$crawler] as $domain) {
                if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                    $matches = true;
                    break;
                }
            }

            if (! $matches) {
                return false;
            }

            // Forward-confirm: the name must point back at the same IP.
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $records = @dns_get_record($host, DNS_AAAA) ?: [];
                $addresses = array_map(static fn (array $r): string => (string) inet_ntop((string) inet_pton((string) ($r['ipv6'] ?? '::'))), $records);

                return in_array((string) inet_ntop((string) inet_pton($ip)), $addresses, true);
            }

            return in_array($ip, @gethostbynamel($host) ?: [], true);
        });
    }
}
