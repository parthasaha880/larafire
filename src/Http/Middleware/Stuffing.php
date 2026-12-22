<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Larafire\Services\StuffingDetector;
use Symfony\Component\HttpFoundation\Response;

/**
 * Account enumeration through password reset, OTP and sign-up forms: one IP asking for many
 * different emails or phone numbers. Failed sign-ins are counted by the login event listener.
 */
class Stuffing extends AbstractFirewallMiddleware
{
    protected string $middleware = 'stuffing';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $this->config->middlewareEnabled('stuffing') || ! $this->onIdentifierPath($request)) {
            return $next($request);
        }

        if (app(StuffingDetector::class)->identifierRequest($request)) {
            return $this->deny($request);
        }

        return $next($request);
    }

    protected function attackDetected(Request $request): bool
    {
        return false;
    }

    private function onIdentifierPath(Request $request): bool
    {
        $path = trim($request->path(), '/');

        foreach ((array) ($this->config->middleware('stuffing')['identifier_paths'] ?? []) as $pattern) {
            if (Str::is(trim((string) $pattern, '/'), $path)) {
                return true;
            }
        }

        return false;
    }
}
