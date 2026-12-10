<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Referrer extends AbstractFirewallMiddleware
{
    protected string $middleware = 'referrer';

    protected function attackDetected(Request $request): bool
    {
        $referer = (string) $request->headers->get('referer', '');
        $config = $this->config->middleware($this->middleware);
        $block = (array) ($config['block'] ?? []);
        $allow = (array) ($config['allow'] ?? []);

        foreach ($block as $needle) {
            if ($needle !== '' && stripos($referer, (string) $needle) !== false) {
                return true;
            }
        }

        if ($allow === [] || $referer === '') {
            return false;
        }

        foreach ($allow as $needle) {
            if ($needle !== '' && stripos($referer, (string) $needle) !== false) {
                return false;
            }
        }

        return true;
    }
}
