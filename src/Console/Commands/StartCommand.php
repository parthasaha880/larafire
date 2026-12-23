<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Console\Commands\Concerns\ControlsFirewallSwitch;

class StartCommand extends Command
{
    use Concerns\RespectsCliMode;
    use ControlsFirewallSwitch;

    protected $signature = 'larafire:start';

    protected $description = 'Turn the firewall on (the master switch in Settings)';

    public function handle(): int
    {
        if (! $this->settingsReady()) {
            return self::FAILURE;
        }

        $wasOn = $this->firewallEnabled();

        $this->switchFirewall(true);
        $this->flushFirewallCaches();

        $wasOn
            ? $this->components->info('LaraFire was already running. It is protecting requests.')
            : $this->components->info('LaraFire started. Requests are filtered again.');

        $this->warnIfDormant();

        return self::SUCCESS;
    }
}
