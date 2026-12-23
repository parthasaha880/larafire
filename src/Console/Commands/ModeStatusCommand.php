<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Support\LarafireModes;

class ModeStatusCommand extends Command
{
    protected $signature = 'larafire:mode:status
                            {--json : Print the modes as JSON}';

    protected $description = 'Show whether GUI mode (admin pages) and CLI mode (artisan commands) are on';

    public function handle(): int
    {
        $modes = LarafireModes::current();
        $source = LarafireModes::source();

        if ($this->option('json')) {
            $this->line((string) json_encode($modes + ['label' => LarafireModes::label($modes), 'source' => $source], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $prefix = trim((string) config('firewall.route_prefix', 'admin'), '/');

        $this->components->info('LaraFire mode: '.LarafireModes::label($modes));
        $this->components->twoColumnDetail('GUI mode', $modes['gui'] ? '<fg=green>on</> — admin pages at /'.($prefix === '' ? '' : $prefix.'/').'firewall' : '<fg=yellow>off</>');
        $this->components->twoColumnDetail('CLI mode', $modes['cli'] ? '<fg=green>on</> — php artisan larafire:help lists the commands' : '<fg=yellow>off</>');
        $this->components->twoColumnDetail('Set by', $source === 'settings'
            ? 'larafire:mode / larafire:install (saved in settings)'
            : '.env (FIREWALL_GUI, FIREWALL_CLI) — nothing saved yet');
        $this->components->twoColumnDetail('Firewall protection', 'works in every mode');
        $this->newLine();
        $this->line('  <fg=gray>Switch: php artisan larafire:mode gui|cli|both · one mode: --enable / --disable</>');

        return self::SUCCESS;
    }
}
