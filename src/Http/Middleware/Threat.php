<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Larafire\Services\ThreatFeeds;

/**
 * Threat intelligence: IPs on the downloaded reputation feeds (FireHOL, Spamhaus DROP,
 * blocklist.de, …), and requests that point at a domain on a malware domain feed.
 * Update the feeds with php artisan larafire:feeds (the scheduler runs it daily).
 */
class Threat extends AbstractFirewallMiddleware
{
    protected string $middleware = 'threat';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $feeds = app(ThreatFeeds::class);

        if (($config['block_ips'] ?? true) && ($feed = $feeds->ipListed($request->ip())) !== null) {
            $this->detail($request, 'Listed on '.$feed);

            return true;
        }

        if (($config['block_tor'] ?? false) && $feeds->isTor($request->ip())) {
            $this->detail($request, 'Tor exit node');

            return true;
        }

        if ($config['block_domains'] ?? true) {
            $urls = [(string) $request->header('Referer', '')];
            $input = $request->all();
            array_walk_recursive($input, static function ($value) use (&$urls): void {
                if (is_string($value) && str_contains($value, '://')) {
                    $urls[] = $value;
                }
            });

            foreach ($urls as $value) {
                if ($value === '' || ! preg_match_all('#https?://([a-z0-9.-]+)#i', $value, $matches)) {
                    continue;
                }

                foreach ($matches[1] as $host) {
                    if (strcasecmp($host, $request->getHost()) !== 0 && ($feed = $feeds->domainListed($host)) !== null) {
                        $this->detail($request, $host.' is listed on '.$feed);

                        return true;
                    }
                }
            }
        }

        return false;
    }

    protected function severity(): string
    {
        return 'high';
    }
}
