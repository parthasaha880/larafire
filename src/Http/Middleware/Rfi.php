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

    /**
     * Inspect only user input + request URI.
     *
     * Browsers send a full "https://…" Referer on every in-site navigation (and some
     * User-Agents embed URLs, e.g. "+http://…"), so scanning those headers would flag
     * every organic visitor as an RFI attempt and auto-block their IP.
     *
     * @return list<string>
     */
    protected function inspectableValues(Request $request): array
    {
        $except = (array) ($this->config->middleware($this->middleware)['except_inputs'] ?? []);
        $values = [];

        foreach ($request->all() as $key => $value) {
            if (in_array((string) $key, $except, true)) {
                continue;
            }

            if (is_array($value)) {
                array_walk_recursive($value, static function ($item) use (&$values): void {
                    if (is_scalar($item) || $item === null) {
                        $values[] = (string) $item;
                    }
                });
            } elseif (is_scalar($value) || $value === null) {
                $values[] = (string) $value;
            }
        }

        $values[] = (string) $request->getRequestUri();

        return $values;
    }
}
