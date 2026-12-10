<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Larafire\Services\FirewallGeoService;

class Country extends AbstractFirewallMiddleware
{
    protected string $middleware = 'country';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->config->middleware($this->middleware);
        $mode = (string) ($config['mode'] ?? 'disabled');

        if ($mode === 'disabled' || $mode === '') {
            return false;
        }

        $geo = app(FirewallGeoService::class)->lookup($request->ip(), $request);
        $code = strtoupper((string) ($geo['country_code'] ?? ''));

        if ($code === '' || $code === 'LO') {
            return (bool) ($config['block_unknown'] ?? false);
        }

        $blocked = array_map('strtoupper', array_filter((array) ($config['block'] ?? [])));
        $allowed = array_map('strtoupper', array_filter((array) ($config['allow'] ?? [])));

        // DB rules (group=country) also contribute ISO codes.
        foreach ($this->config->databaseRulesFor('country') as $rule) {
            $pattern = strtoupper(trim((string) ($rule['pattern'] ?? '')));
            if ($pattern === '') {
                continue;
            }

            if (($rule['action'] ?? 'block') === 'allow') {
                $allowed[] = $pattern;
            } else {
                $blocked[] = $pattern;
            }
        }

        $blocked = array_values(array_unique($blocked));
        $allowed = array_values(array_unique($allowed));

        if ($mode === 'blocklist') {
            return in_array($code, $blocked, true);
        }

        if ($mode === 'allowlist') {
            if ($allowed === []) {
                return false;
            }

            return ! in_array($code, $allowed, true);
        }

        return false;
    }
}
