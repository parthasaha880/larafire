<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rate limiting per IP: a global limit and per-route limits (sign-in, password reset, OTP,
 * sign-up, API by default). Over a limit the request gets 429 with Retry-After; an IP that keeps
 * hitting limits is banned (auto-block counts the windows it exceeded, not each request).
 */
class Rate extends AbstractFirewallMiddleware
{
    protected string $middleware = 'rate';

    private int $retryAfter = 60;

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $ip = (string) $request->ip();
        $path = trim($request->path(), '/');
        $method = strtoupper($request->method());

        foreach ((array) ($config['routes'] ?? []) as $route) {
            if (! is_array($route) || ! $this->routeMatches($route, $path, $method)) {
                continue;
            }

            if ($this->exceeded('route.'.($route['name'] ?? md5(json_encode($route) ?: '')), $ip, (int) ($route['limit'] ?? 0), (int) ($route['window'] ?? 60))) {
                $this->detail($request, sprintf('%s: over %d requests in %d s', (string) ($route['name'] ?? $path), (int) $route['limit'], (int) $route['window']));

                return true;
            }
        }

        $global = (array) ($config['global'] ?? []);

        if ($this->exceeded('global', $ip, (int) ($global['limit'] ?? 0), (int) ($global['window'] ?? 60))) {
            $this->detail($request, sprintf('Over %d requests in %d s', (int) $global['limit'], (int) $global['window']));

            return true;
        }

        return false;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        if ($response->getStatusCode() === 429 && $request->attributes->get('larafire.blocked') === true) {
            $response->headers->set('Retry-After', (string) $this->retryAfter);
        }

        return $response;
    }

    protected function denyStatus(): ?int
    {
        return 429;
    }

    protected function severity(): string
    {
        return 'low';
    }

    /**
     * @param  array<string, mixed>  $route
     */
    private function routeMatches(array $route, string $path, string $method): bool
    {
        $methods = array_map('strtoupper', (array) ($route['methods'] ?? ['*']));

        if (! in_array('*', $methods, true) && ! in_array($method, $methods, true)) {
            return false;
        }

        foreach ((array) ($route['paths'] ?? []) as $pattern) {
            $pattern = trim((string) $pattern, '/');

            if ($pattern !== '' && Str::is($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    private function exceeded(string $name, string $ip, int $limit, int $window): bool
    {
        if ($limit <= 0) {
            return false;
        }

        $window = max(1, $window);
        $key = "firewall.rate.{$name}.{$ip}";

        if (RateLimiter::hit($key, $window) <= $limit) {
            return false;
        }

        $this->retryAfter = max(1, RateLimiter::availableIn($key));

        return true;
    }

    /**
     * Log and count only the first refused request of a window, so a flood is one log line.
     */
    protected function shouldRecord(Request $request): bool
    {
        return Cache::add('firewall.rate.logged.'.$request->ip().'.'.md5((string) $request->attributes->get('larafire.detail')), true, $this->retryAfter);
    }
}
