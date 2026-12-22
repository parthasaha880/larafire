<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

/**
 * HTTP header injection / response splitting: a CR or LF (raw or encoded) followed by a header
 * name, in the URL, query string, cookies and header values. Form fields, which hold line breaks
 * legitimately, are checked only for the header names an injection needs.
 */
class Crlf extends AbstractFirewallMiddleware
{
    protected string $middleware = 'crlf';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $strict = (array) ($config['patterns'] ?? []);

        $values = [(string) $request->server('REQUEST_URI', ''), (string) $request->getRequestUri()];

        foreach ($request->query->all() as $value) {
            $this->collect($value, $values);
        }

        foreach ($request->cookies->all() as $value) {
            $this->collect($value, $values);
        }

        foreach ($request->headers->all() as $name => $headerValues) {
            if (in_array($name, ['cookie', 'authorization'], true)) {
                continue;
            }

            foreach ((array) $headerValues as $value) {
                $values[] = (string) $value;
            }
        }

        foreach ($values as $value) {
            if ($value !== '' && $this->valueMatchesPatterns($value, $strict)) {
                $this->detail($request, 'Matched: '.$value);

                return true;
            }
        }

        $loose = (array) ($config['input_patterns'] ?? []);

        foreach ($request->post() as $key => $value) {
            $inputs = [];
            $this->collect($value, $inputs);

            foreach ($inputs as $input) {
                if ($input !== '' && $this->valueMatchesPatterns($input, $loose)) {
                    $this->detail($request, 'Field '.$key.': '.$input);

                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $values
     */
    private function collect(mixed $value, array &$values): void
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                $this->collect($item, $values);
            }

            return;
        }

        if (is_scalar($value)) {
            $values[] = (string) $value;
        }
    }
}
