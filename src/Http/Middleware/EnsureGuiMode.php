<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Larafire\Support\LarafireModes;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin pages are GUI mode. With GUI mode off (php artisan larafire:mode cli) they answer
 * with a short page that names the command to turn them back on. Runs after the admin group's
 * auth middleware, so only signed-in users see it. The firewall itself keeps protecting requests.
 */
class EnsureGuiMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (LarafireModes::gui()) {
            return $next($request);
        }

        $message = 'The LaraFire web interface is turned off (CLI mode). Turn it on with: php artisan larafire:mode gui --enable';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'mode' => LarafireModes::current()], 403);
        }

        return response()->view('firewall::errors.gui-off', [], 403);
    }
}
