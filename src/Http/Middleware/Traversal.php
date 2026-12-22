<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

/**
 * Directory and path traversal: ../ sequences in any encoding (double, %c0%af overlong UTF-8,
 * backslashes), null bytes and Windows system paths, in the path and in every input.
 */
class Traversal extends AbstractFirewallMiddleware
{
    protected string $middleware = 'traversal';

    protected function attackDetected(Request $request): bool
    {
        return $this->matchesPatterns($request, (array) ($this->ruleConfig()['patterns'] ?? []));
    }

    /**
     * @return list<string>
     */
    protected function inspectableValues(Request $request): array
    {
        $values = parent::inspectableValues($request);
        // The raw path before Laravel decodes it, where encoded traversal hides.
        $values[] = (string) $request->server('REQUEST_URI', '');

        return array_values(array_unique($values));
    }
}
