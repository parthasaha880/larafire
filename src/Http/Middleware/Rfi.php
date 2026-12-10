<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Rfi extends AbstractFirewallMiddleware
{
    protected string $middleware = 'rfi';

    protected function attackDetected(Request $request): bool
    {
        return $this->matchesPatterns($request, (array) ($this->config->middleware($this->middleware)['patterns'] ?? []));
    }
}
