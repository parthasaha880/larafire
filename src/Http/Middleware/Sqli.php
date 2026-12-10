<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Sqli extends AbstractFirewallMiddleware
{
    protected string $middleware = 'sqli';

    protected function attackDetected(Request $request): bool
    {
        return $this->matchesPatterns($request, (array) ($this->config->middleware($this->middleware)['patterns'] ?? []));
    }

    /**
     * Strip SQL comments and collapse whitespace so comment/paren obfuscation still matches.
     */
    protected function normalizeInspectableValue(string $value): string
    {
        $normalized = preg_replace('#/\*.*?\*/#s', ' ', $value) ?? $value;
        $normalized = preg_replace('/--[^\r\n]*/', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/#[^\r\n]*/', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;

        return trim($normalized);
    }
}
