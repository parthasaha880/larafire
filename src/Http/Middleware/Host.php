<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Host header validation: requests for a host the app does not serve are how password-reset
 * poisoning and cache poisoning start. Allowed: the host of APP_URL and the hosts listed in the
 * rule (wildcards like *.example.com). Not enforced while APP_URL is still localhost and no host
 * is listed, so a fresh install is never locked out.
 */
class Host extends AbstractFirewallMiddleware
{
    protected string $middleware = 'host';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $raw = (string) $request->headers->get('Host', '');

        // Characters no host name has: user info, spaces, slashes, quotes.
        if ($raw !== '' && preg_match('/[@\s\/\\\\"\'<>]/', $raw) === 1) {
            $this->detail($request, 'Malformed Host header: '.$raw);

            return true;
        }

        try {
            $host = strtolower($request->getHost());
        } catch (\Throwable) {
            $this->detail($request, 'Invalid Host header: '.$raw);

            return true;
        }

        $allowed = array_map('strtolower', array_filter((array) ($config['allowed_hosts'] ?? [])));
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($appHost !== '' && ! in_array($appHost, ['localhost', '127.0.0.1'], true)) {
            $allowed[] = $appHost;
        }

        if ($allowed === []) {
            return false;
        }

        if (app()->environment('local')) {
            array_push($allowed, 'localhost', '127.0.0.1', '*.test', '*.localhost');
        }

        if (($config['block_ip_hosts'] ?? false) === false && filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }

        foreach ($allowed as $pattern) {
            if ($host === $pattern || Str::is($pattern, $host)) {
                return false;
            }
        }

        $this->detail($request, 'Unknown host '.$host);

        return true;
    }

    protected function severity(): string
    {
        return 'low';
    }
}
