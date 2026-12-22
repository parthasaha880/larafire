<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

/**
 * Remote code execution: shell command injection, PHP / Java / Python / Node process calls,
 * Log4Shell lookups, template injection and Shellshock.
 */
class Rce extends AbstractFirewallMiddleware
{
    protected string $middleware = 'rce';

    protected function attackDetected(Request $request): bool
    {
        return $this->matchesPatterns($request, (array) ($this->ruleConfig()['patterns'] ?? []));
    }

    protected function severity(): string
    {
        return 'high';
    }
}
