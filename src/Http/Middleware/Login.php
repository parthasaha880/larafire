<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pass-through marker middleware. Failed logins are handled by FailedLoginListener.
 */
class Login
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
