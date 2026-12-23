<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Services\FirewallConfig;
use Larafire\Services\Lockdown;

class LockdownCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:lockdown
                            {state? : on, off or status (default: status)}
                            {--minutes= : End the lockdown by itself after this many minutes}
                            {--reason= : Why (shown on the dashboard and in alerts)}
                            {--challenge : Also show the browser check to every visitor}';

    protected $description = 'Emergency lockdown: strictest protection for everyone during an attack';

    public function handle(FirewallConfig $config, Lockdown $lockdown): int
    {
        $state = strtolower((string) ($this->argument('state') ?? 'status'));

        if ($state === 'on') {
            $minutes = $this->option('minutes') !== null ? max(1, (int) $this->option('minutes')) : null;
            $lockdown->on($minutes, $this->option('reason') ?: null, (bool) $this->option('challenge'), 'console');
            $this->components->warn('Emergency lockdown is ON'.($minutes ? " for {$minutes} minutes" : ' until you run larafire:lockdown off').'.');
            $this->line('  Every check blocks (Monitor only is ignored) and the Advanced profile applies'.($this->option('challenge') ? '; every visitor gets the browser check.' : '.'));

            return self::SUCCESS;
        }

        if ($state === 'off') {
            $lockdown->off('console');
            $this->components->info('Emergency lockdown is off. Your own profile applies again.');

            return self::SUCCESS;
        }

        $status = $config->lockdown();

        if (! $status['active']) {
            $this->components->info('No lockdown. Turn it on with: php artisan larafire:lockdown on --minutes=60');

            return self::SUCCESS;
        }

        $this->components->warn('Emergency lockdown is ON');
        $this->components->twoColumnDetail('Since', $status['since'] ? date('Y-m-d H:i', $status['since']) : '-');
        $this->components->twoColumnDetail('Ends', $status['until'] ? date('Y-m-d H:i', $status['until']) : 'when turned off');
        $this->components->twoColumnDetail('By', (string) ($status['by'] ?? '-'));
        $this->components->twoColumnDetail('Reason', (string) ($status['reason'] ?? '-'));
        $this->components->twoColumnDetail('Browser check for everyone', $status['challenge'] ? 'yes' : 'no');

        return self::SUCCESS;
    }
}
