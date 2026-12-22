<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

/**
 * Insecure deserialization: PHP serialized objects and phar://, Java serialized streams,
 * .NET BinaryFormatter / Json.NET gadgets, Python pickle, YAML object tags and node-serialize,
 * in inputs, the raw body and plain (unencrypted) cookies.
 */
class Deserialize extends AbstractFirewallMiddleware
{
    protected string $middleware = 'deserialize';

    protected function attackDetected(Request $request): bool
    {
        return $this->matchesPatterns($request, (array) ($this->ruleConfig()['patterns'] ?? []));
    }

    protected function severity(): string
    {
        return 'high';
    }

    /**
     * @return list<string>
     */
    protected function inspectableValues(Request $request): array
    {
        $values = parent::inspectableValues($request);

        foreach ($request->cookies->all() as $value) {
            if (is_string($value) && $value !== '') {
                $values[] = $value;
            }
        }

        $body = (string) $request->getContent();
        if ($body !== '' && ! str_starts_with((string) $request->header('Content-Type', ''), 'multipart/')) {
            $values[] = substr($body, 0, 65536);
        }

        return $values;
    }
}
