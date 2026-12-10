<?php

namespace Larafire\Support;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Larafire\Http\Middleware\Firewall;
use Throwable;

final class MiddlewareGroupAttacher
{
    /**
     * Prepend the WAF to every configured middleware group (web, mobile, api, …).
     *
     * @param  list<string>|null  $groups
     */
    public function attach(?array $groups = null): void
    {
        if (! config('firewall.auto_attach_middleware', true)) {
            return;
        }

        $groups ??= array_values(array_filter(array_map(
            'strval',
            (array) config('firewall.middleware_groups', ['web', 'mobile', 'api'])
        )));

        if ($groups === []) {
            return;
        }

        /** @var Router $router */
        $router = app('router');

        foreach ($groups as $group) {
            $group = trim($group);

            if ($group === '') {
                continue;
            }

            try {
                $router->prependMiddlewareToGroup($group, Firewall::class);
            } catch (Throwable) {
                // Group may not exist yet; bootstrap/app.php can still attach it.
            }
        }

        // Laravel 11+ HTTP kernel also tracks groups — keep them in sync when available.
        try {
            $kernel = app(HttpKernel::class);

            if (method_exists($kernel, 'prependToMiddlewarePriority')) {
                $kernel->prependToMiddlewarePriority(Firewall::class);
            }
        } catch (Throwable) {
            // Non-HTTP context (artisan, queue) — ignore.
        }
    }

    /**
     * Snippet for bootstrap/app.php covering all configured groups.
     */
    public static function bootstrapSnippet(): string
    {
        $groups = (array) config('firewall.middleware_groups', ['web', 'mobile', 'api']);
        $lines = [
            '->withMiddleware(function (Middleware $middleware) {',
            '    foreach (config(\'firewall.middleware_groups\', [\'web\', \'mobile\', \'api\']) as $group) {',
            '        $middleware->prependToGroup($group, \\Larafire\\Http\\Middleware\\Firewall::class);',
            '    }',
            '})',
        ];

        unset($groups);

        return implode(PHP_EOL, $lines);
    }
}
