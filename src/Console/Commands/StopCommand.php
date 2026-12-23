<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Larafire\Console\Commands\Concerns\ControlsFirewallSwitch;

class StopCommand extends Command
{
    use Concerns\RespectsCliMode;
    use ConfirmableTrait;
    use ControlsFirewallSwitch;

    protected $signature = 'larafire:stop
                            {--force : Do not ask for confirmation in production}';

    protected $description = 'Turn the firewall off: every request passes through unchecked until larafire:start';

    public function handle(): int
    {
        if (! $this->settingsReady()) {
            return self::FAILURE;
        }

        if (! $this->confirmToProceed('LaraFire will stop checking requests: nothing is blocked or logged until you run larafire:start.')) {
            return self::FAILURE;
        }

        $wasOn = $this->firewallEnabled();

        $this->switchFirewall(false);
        $this->flushFirewallCaches();

        $wasOn
            ? $this->components->warn('LaraFire stopped. Requests are NOT filtered, blocked or logged.')
            : $this->components->info('LaraFire was already stopped.');

        $this->line('  Turn it back on with <options=bold>php artisan larafire:start</>.');
        $this->newLine();

        return self::SUCCESS;
    }
}
