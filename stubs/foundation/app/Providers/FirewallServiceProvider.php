<?php

namespace Modules\Firewall\Providers;

use Mrj\Foundation\Support\ModuleServiceProvider;

/**
 * Thin Foundation bridge for Larafire.
 *
 * Owns only module menu + permissions discovery. WAF runtime, routes, and
 * admin pages remain in parthasaha880/larafire.
 */
class FirewallServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Firewall';

    protected string $nameLower = 'firewall';

    public function register(): void
    {
        parent::register();
    }

    public function boot(): void
    {
        parent::boot();
    }
}
