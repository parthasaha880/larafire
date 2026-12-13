<?php

namespace Larafire\Console\Commands\Concerns;

use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallRule;
use Larafire\Models\FirewallSetting;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallService;
use Larafire\Support\FirewallAccess;
use Larafire\Support\LegacyFirewallModule;

/**
 * The master switch (Settings → "Firewall enabled"), shared by larafire:start / stop / restart / status.
 *
 * The switch is stored in firewall_settings and wins over FIREWALL_ENABLED in .env, so turning it
 * on or off here works even when config is cached and needs no deploy.
 */
trait ControlsFirewallSwitch
{
    /** False (with an error printed) when the firewall tables are missing. */
    protected function settingsReady(): bool
    {
        try {
            FirewallSetting::query()->exists();

            return true;
        } catch (\Throwable) {
            $this->components->error('The LaraFire tables are missing. Run php artisan migrate (or php artisan larafire:install) first.');

            return false;
        }
    }

    protected function switchFirewall(bool $on): void
    {
        FirewallSetting::putValue('enabled', ['value' => $on]);
    }

    /** "settings" when the switch was set in the admin or by these commands, else ".env". */
    protected function switchSource(): string
    {
        FirewallSetting::forgetCache();
        $override = FirewallSetting::getValue('enabled');

        return is_array($override) && array_key_exists('value', $override) ? 'settings' : '.env';
    }

    protected function envSwitch(): bool
    {
        return (bool) config('firewall.enabled', true);
    }

    /**
     * Drop every cache the firewall reads on each request: settings, rules, pattern checks,
     * permissions and the per-IP allow/block lookups.
     *
     * @return int number of IP lookups cleared
     */
    protected function flushFirewallCaches(): int
    {
        FirewallSetting::forgetCache();
        FirewallRule::forgetCache();
        FirewallAccess::forgetPermissionsCache();

        $firewall = app(FirewallService::class);
        $cleared = 0;

        foreach (FirewallIp::query()->distinct()->pluck('ip') as $ip) {
            $firewall->clearIpCache((string) $ip);
            $cleared++;
        }

        return $cleared;
    }

    protected function firewallEnabled(): bool
    {
        FirewallSetting::forgetCache();

        return app(FirewallConfig::class)->enabled();
    }

    /** An old Modules/Firewall module keeps LaraFire dormant whatever the switch says. */
    protected function warnIfDormant(): void
    {
        try {
            $dormant = LegacyFirewallModule::isActive();
        } catch (\Throwable) {
            $dormant = false;
        }

        if ($dormant) {
            $this->components->warn('An old Modules/Firewall module is still enabled, so LaraFire is dormant and filters nothing. Run php artisan larafire:install to replace it.');
        }
    }
}
