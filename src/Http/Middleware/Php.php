<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Php extends AbstractFirewallMiddleware
{
    protected string $middleware = 'php';

    protected function attackDetected(Request $request): bool
    {
        return $this->matchesPatterns($request, (array) ($this->config->middleware($this->middleware)['patterns'] ?? []));
    }
}
