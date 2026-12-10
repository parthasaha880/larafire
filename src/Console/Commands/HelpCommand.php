<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Enums\FrontendStack;
use Larafire\Enums\RuntimeFlavor;
use Larafire\Support\FrontendDetector;
use Larafire\Support\RuntimeManager;

class HelpCommand extends Command
{
    protected $signature = 'larafire:help';

    protected $description = 'Show Larafire commands, options, and current config';

    public function handle(RuntimeManager $runtime, FrontendDetector $frontends): int
    {
        $this->components->info('Larafire — Web Application Firewall for Laravel');
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Commands</>');
        $this->components->twoColumnDetail('larafire:install', 'Install package (runtime + frontend prompts)');
        $this->components->twoColumnDetail('larafire:uninstall', 'Remove published assets and env keys');
        $this->components->twoColumnDetail('larafire:help', 'Show this help');
        $this->components->twoColumnDetail('larafire:send-report', 'Email the security report');
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Install options</>');
        $this->components->twoColumnDetail('--flavor=', 'auto | laravel | go | rust');
        $this->components->twoColumnDetail('--frontend=', 'auto | blade | vue | react | api');
        $this->components->twoColumnDetail('--no-migrate', 'Skip migrations');
        $this->components->twoColumnDetail('--force', 'Overwrite published files');
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Uninstall options</>');
        $this->components->twoColumnDetail('--force', 'Skip confirmation');
        $this->components->twoColumnDetail('--keep-data', 'Keep firewall DB tables');
        $this->components->twoColumnDetail('--keep-config', 'Keep published config/views');
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Runtimes</>');
        foreach (RuntimeFlavor::cases() as $flavor) {
            $this->components->twoColumnDetail($flavor->value, $flavor->label().' — '.$flavor->description());
        }
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Frontends</>');
        foreach (FrontendStack::cases() as $stack) {
            $this->components->twoColumnDetail($stack->value, $stack->label().' — '.$stack->description());
        }
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Current status</>');
        $this->components->twoColumnDetail('Enabled', config('firewall.enabled') ? 'yes' : 'no');
        $this->components->twoColumnDetail('Runtime flavor', (string) config('firewall.runtime.flavor', 'auto'));
        $this->components->twoColumnDetail('Resolved engine', $runtime->engine()->label());
        $this->components->twoColumnDetail('Frontend stack', (string) config('firewall.frontend.stack', 'auto'));
        $this->components->twoColumnDetail('Detected frontend', $frontends->resolve()->label());
        $this->components->twoColumnDetail('Admin prefix', '/'.trim((string) config('firewall.route_prefix', 'admin'), '/').'/firewall');
        $this->components->twoColumnDetail('Middleware groups', implode(', ', (array) config('firewall.middleware_groups', [])));
        $this->components->twoColumnDetail('Auto-attach', config('firewall.auto_attach_middleware', true) ? 'yes' : 'no');
        $this->components->twoColumnDetail('Native binary', $runtime->binaryPath() ?: '—');
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Quick start</>');
        $this->components->bulletList([
            'php artisan larafire:install',
            'Protects middleware groups from FIREWALL_MIDDLEWARE_GROUPS (default: web,mobile,api)',
            'Add custom groups/channels in config/firewall.php as needed',
            'Open /admin/firewall',
            'php artisan larafire:uninstall   # when removing',
        ]);

        return self::SUCCESS;
    }
}
