<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Xss extends AbstractFirewallMiddleware
{
    protected string $middleware = 'xss';

    protected function attackDetected(Request $request): bool
    {
        return $this->matchesPatterns($request, (array) ($this->config->middleware($this->middleware)['patterns'] ?? []));
    }
}
