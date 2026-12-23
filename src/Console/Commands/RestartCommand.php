<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Console\Commands\Concerns\ControlsFirewallSwitch;

class RestartCommand extends Command
{
    use Concerns\RespectsCliMode;
    use ControlsFirewallSwitch;

    protected $signature = 'larafire:restart';

    protected $description = 'Clear the firewall caches (settings, rules, IP lists) and turn the firewall on';

    public function handle(): int
    {
        if (! $this->settingsReady()) {
            return self::FAILURE;
        }

        $this->components->task('Stopping', function (): bool {
            $this->switchFirewall(false);

            return true;
        });

        $ips = 0;
        $this->components->task('Clearing settings, rules and IP-list caches', function () use (&$ips): bool {
            $ips = $this->flushFirewallCaches();

            return true;
        });

        $this->components->task('Starting', function (): bool {
            $this->switchFirewall(true);
            $this->flushFirewallCaches();

            return $this->firewallEnabled();
        });

        $this->components->info('LaraFire restarted with fresh settings, rules and IP lists ('.$ips.' cached IP lookups cleared).');

        if (app()->configurationIsCached()) {
            $this->line('  Config is cached: if you changed .env or config/firewall.php, also run <options=bold>php artisan config:clear</>.');
            $this->newLine();
        }

        $this->warnIfDormant();

        return self::SUCCESS;
    }
}
