<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Session extends AbstractFirewallMiddleware
{
    protected string $middleware = 'session';

    protected function attackDetected(Request $request): bool
    {
        $patterns = (array) ($this->config->middleware($this->middleware)['patterns'] ?? []);

        if ($patterns === []) {
            return false;
        }

        foreach ($request->cookies->all() as $value) {
            if (! is_scalar($value) && $value !== null) {
                continue;
            }

            if ($this->valueMatchesPatterns((string) $value, $patterns)) {
                return true;
            }
        }

        return false;
    }
}
