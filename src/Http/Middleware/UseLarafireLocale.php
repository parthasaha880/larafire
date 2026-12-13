<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Larafire\Support\Languages;
use Symfony\Component\HttpFoundation\Response;

/**
 * LaraFire admin pages: relative dates ("3 minutes ago") in the LaraFire language. The app
 * locale is left alone, so the host's own chrome keeps its language.
 */
class UseLarafireLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = larafire_locale();

        if ($locale !== 'en') {
            try {
                Carbon::setLocale(Languages::carbonLocale($locale));
            } catch (\Throwable) {
                // Unknown to Carbon: English dates.
            }
        }

        return $next($request);
    }
}
