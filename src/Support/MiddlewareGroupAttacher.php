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

        try {
            $kernel = app(HttpKernel::class);
        } catch (Throwable) {
            $kernel = null;
        }

        foreach ($groups as $group) {
            $group = trim($group);

            if ($group === '') {
                continue;
            }

            // Register with the HTTP kernel first: the kernel re-syncs its own group list to the
            // router (setMiddlewareGroups, prependToMiddlewarePriority, …), which would silently
            // drop a router-only prepend and leave the app unprotected.
            try {
                if ($kernel !== null && method_exists($kernel, 'prependMiddlewareToGroup')
                    && method_exists($kernel, 'getMiddlewareGroups')
                    && array_key_exists($group, $kernel->getMiddlewareGroups())) {
                    $kernel->prependMiddlewareToGroup($group, Firewall::class);
                }
            } catch (Throwable) {
                // Fall through to the router.
            }

            try {
                $router->prependMiddlewareToGroup($group, Firewall::class);
            } catch (Throwable) {
                // Group may not exist yet; bootstrap/app.php can still attach it.
            }
        }

        // Behaviour monitoring also needs the responses of URLs that match no route (scanners).
        try {
            if ($kernel !== null && method_exists($kernel, 'pushMiddleware')
                && ! (method_exists($kernel, 'hasMiddleware') && $kernel->hasMiddleware(\Larafire\Http\Middleware\ObserveResponses::class))) {
                $kernel->pushMiddleware(\Larafire\Http\Middleware\ObserveResponses::class);
            }
        } catch (Throwable) {
        }

        // Run the WAF before other middleware in the same group.
        try {
            if ($kernel !== null && method_exists($kernel, 'prependToMiddlewarePriority')) {
                $kernel->prependToMiddlewarePriority(Firewall::class);
            }
        } catch (Throwable) {
            // Non-HTTP context (artisan, queue) — ignore.
        }

        // Priority changes re-sync kernel groups to the router; re-apply in case a group exists only on the router.
        foreach ($groups as $group) {
            try {
                $router->prependMiddlewareToGroup(trim($group), Firewall::class);
            } catch (Throwable) {
            }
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
