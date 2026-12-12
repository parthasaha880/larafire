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

            $value = (string) $value;

            // Laravel-encrypted cookies (XSRF-TOKEN, session, …) are random base64 that is
            // re-issued on every response; patterns like "on\w+=" randomly match them.
            if ($this->isEncryptedPayload($value)) {
                continue;
            }

            if ($this->valueMatchesPatterns($value, $patterns)) {
                return true;
            }
        }

        return false;
    }

    private function isEncryptedPayload(string $value): bool
    {
        if ($value === '' || ! preg_match('#^[A-Za-z0-9+/]+={0,2}$#', $value)) {
            return false;
        }

        $decoded = json_decode((string) base64_decode($value, true), true);

        return is_array($decoded) && isset($decoded['iv'], $decoded['value'], $decoded['mac']);
    }
}
