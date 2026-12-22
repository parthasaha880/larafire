<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Larafire\Services\BehaviorMonitor;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global and passive: feeds every response to the behaviour monitor, also requests that match no
 * route. Scanners mostly hit pages that do not exist, and route-group middleware never sees those.
 */
class ObserveResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            app(BehaviorMonitor::class)->observe($request, $response);
        } catch (\Throwable) {
            // Never break the response cycle.
        }
    }
}
