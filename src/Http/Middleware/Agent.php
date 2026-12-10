<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Agent extends AbstractFirewallMiddleware
{
    protected string $middleware = 'agent';

    protected function attackDetected(Request $request): bool
    {
        $ua = strtolower(trim((string) $request->userAgent()));
        $config = $this->config->middleware($this->middleware);

        if (($config['block_empty_user_agent'] ?? false) && $ua === '') {
            return true;
        }

        foreach (['browsers', 'platforms', 'devices'] as $group) {
            $rules = (array) ($config[$group] ?? []);
            $allow = array_map('strtolower', (array) ($rules['allow'] ?? []));
            $block = array_map('strtolower', (array) ($rules['block'] ?? []));

            foreach ($block as $needle) {
                if ($needle !== '' && str_contains($ua, $needle)) {
                    return true;
                }
            }

            if ($allow !== [] && ! $this->containsAny($ua, $allow)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $needles
     */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
