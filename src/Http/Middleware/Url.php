<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Url extends AbstractFirewallMiddleware
{
    protected string $middleware = 'url';

    protected function attackDetected(Request $request): bool
    {
        $path = trim($request->path(), '/');
        $config = $this->config->middleware($this->middleware);
        $suspicious = (array) ($config['suspicious'] ?? []);

        if ($suspicious === []) {
            $suspicious = [
                '.env',
                'wp-admin*',
                'wp-login*',
                'phpmyadmin*',
                'vendor/phpunit*',
                '*.php.bak',
                'xmlrpc.php',
            ];
        }

        foreach ($suspicious as $pattern) {
            if ($this->config->pathMatchesWildcard($path, (string) $pattern)) {
                return true;
            }
        }

        return false;
    }
}
