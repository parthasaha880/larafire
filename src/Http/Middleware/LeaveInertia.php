<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * LaraFire's pages are plain Blade, not Inertia pages. When an Inertia app's own menu links to them
 * with <Link>, Inertia asks for JSON and would show an "invalid Inertia response" dialog. Answer
 * those visits with Inertia's external redirect (409 + X-Inertia-Location) so the browser simply
 * loads the page.
 */
final class LeaveInertia
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->header('X-Inertia') && $request->isMethod('GET')) {
            return response('', 409, ['X-Inertia-Location' => $request->fullUrl()]);
        }

        return $next($request);
    }
}
