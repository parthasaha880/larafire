<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allow only whitelisted IPs (for sensitive admin route groups).
 */
class Whitelist
{
    public function __construct(
        private readonly FirewallConfig $config,
        private readonly FirewallService $firewall,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->enabled()) {
            return $next($request);
        }

        if ($this->firewall->isWhitelisted($request->ip())) {
            return $next($request);
        }

        $this->firewall->log($request, 'whitelist', 'high');

        abort((int) ($this->config->blockOptions()['code'] ?? 403), 'IP is not whitelisted.');
    }
}
