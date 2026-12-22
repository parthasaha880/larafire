<?php

namespace Larafire\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallService;

class FailedLoginListener
{
    public function __construct(
        private readonly FirewallConfig $config,
        private readonly FirewallService $firewall,
        private readonly Request $request,
    ) {}

    public function handle(Failed $event): void
    {
        if ($this->firewall->isWhitelisted($this->request->ip())) {
            return;
        }

        if (! $this->config->middlewareEnabled('login')) {
            app(\Larafire\Services\StuffingDetector::class)->failedLogin($this->request, (array) $event->credentials);

            return;
        }

        $this->firewall->log($this->request, 'login', 'medium');
        $this->firewall->autoBlock($this->request, 'login');

        // Many different accounts from one IP: credential stuffing.
        app(\Larafire\Services\StuffingDetector::class)->failedLogin($this->request, (array) $event->credentials);
    }
}
