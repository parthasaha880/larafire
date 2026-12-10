<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

class Ip extends AbstractFirewallMiddleware
{
    protected string $middleware = 'ip';

    protected function attackDetected(Request $request): bool
    {
        // Blacklist check is handled in the abstract class for the "ip" middleware.
        return false;
    }
}
