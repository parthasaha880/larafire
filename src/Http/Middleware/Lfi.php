<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Lfi extends AbstractFirewallMiddleware
{
    protected string $middleware = 'lfi';

    protected function attackDetected(Request $request): bool
    {
        return $this->matchesPatterns($request, (array) ($this->config->middleware($this->middleware)['patterns'] ?? []));
    }

    /**
     * Decode percent-encoding once (and twice when still encoded) so ..%2f / %2e%2e bypasses match.
     */
    protected function normalizeInspectableValue(string $value): string
    {
        $decoded = rawurldecode($value);
        $lower = strtolower($decoded);

        if (
            str_contains($lower, '%2e')
            || str_contains($lower, '%2f')
            || str_contains($lower, '%5c')
            || str_contains($lower, '%252e')
        ) {
            $decoded = rawurldecode($decoded);
        }

        return $decoded;
    }
}
