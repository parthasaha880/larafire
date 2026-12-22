<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Larafire\Services\TrustedProxies;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Global middleware: applies Settings → Trusted proxies before anything reads the visitor IP.
 * Runs after Laravel's own TrustProxies, so a choice made in LaraFire wins; "app" changes nothing.
 */
final class TrustProxies
{
    public function __construct(private readonly TrustedProxies $proxies) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->proxies->apply($request);
        } catch (Throwable) {
            // Never break a request over the proxy setting.
        }

        return $next($request);
    }
}
