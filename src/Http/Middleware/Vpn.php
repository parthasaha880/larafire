<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Larafire\Services\FirewallGeoService;

class Vpn extends AbstractFirewallMiddleware
{
    protected string $middleware = 'vpn';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->config->middleware($this->middleware);

        $blockVpn = (bool) ($config['block_vpn'] ?? true);
        $blockProxy = (bool) ($config['block_proxy'] ?? true);
        $blockHosting = (bool) ($config['block_hosting'] ?? false);

        if (! $blockVpn && ! $blockProxy && ! $blockHosting) {
            return false;
        }

        $geo = app(FirewallGeoService::class)->lookup($request->ip(), $request);

        if ($blockVpn && ($geo['is_vpn'] ?? false)) {
            return true;
        }

        if ($blockProxy && ($geo['is_proxy'] ?? false)) {
            return true;
        }

        if ($blockHosting && ($geo['is_hosting'] ?? false)) {
            return true;
        }

        return false;
    }
}
