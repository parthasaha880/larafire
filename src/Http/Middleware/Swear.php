<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Swear extends AbstractFirewallMiddleware
{
    protected string $middleware = 'swear';

    protected function attackDetected(Request $request): bool
    {
        $words = array_filter(array_map('strtolower', (array) ($this->config->middleware($this->middleware)['words'] ?? [])));
        if ($words === []) {
            return false;
        }

        foreach ($this->inspectableValues($request) as $value) {
            $haystack = strtolower($value);
            foreach ($words as $word) {
                if ($word !== '' && str_contains($haystack, $word)) {
                    return true;
                }
            }
        }

        return false;
    }
}
