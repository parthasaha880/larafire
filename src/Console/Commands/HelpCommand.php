<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Enums\FrontendStack;
use Larafire\Enums\RuntimeFlavor;
use Larafire\Support\FoundationDetector;
use Larafire\Support\FrontendDetector;
use Larafire\Support\RuntimeManager;
use Larafire\Support\UiLayout;

class HelpCommand extends Command
{
    protected $signature = 'larafire:help';

    protected $description = 'Show Larafire commands, options, and current config';

    public function handle(RuntimeManager $runtime, FrontendDetector $frontends, FoundationDetector $foundation): int
    {
        $this->components->info('Larafire — Web Application Firewall for Laravel');
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Commands</>');
        $this->components->twoColumnDetail('larafire:install', 'Install package (runtime + frontend + Foundation bridge)');
        $this->components->twoColumnDetail('larafire:uninstall', 'Remove published assets and env keys');
        $this->components->twoColumnDetail('larafire:help', 'Show this help');
        $this->components->twoColumnDetail('larafire:loadfakedata', 'Seed exact demo IPs + attack logs');
        $this->components->twoColumnDetail('larafire:removefakedata', 'Remove only those exact fake rows');
        $this->components->twoColumnDetail('firewall:send-report', 'Email the security report');
        $this->components->twoColumnDetail('larafire:status', 'Is the firewall running? Switch, profile, counts (--json)');
        $this->components->twoColumnDetail('larafire:start', 'Turn the firewall on');
        $this->components->twoColumnDetail('larafire:stop', 'Turn the firewall off (--force skips the production prompt)');
        $this->components->twoColumnDetail('larafire:restart', 'Clear settings/rules/IP caches and turn it on');
        $this->components->twoColumnDetail('larafire:dashboard', 'Dashboard summary + Firewall Health (--json)');
        $this->components->twoColumnDetail('larafire:menu', 'How to reach the admin: shortcut button, or add Firewall to your own menu');
        $this->components->twoColumnDetail('larafire:ipallow {ip}', 'Whitelist an IP (--hours=, --reason=)');
        $this->components->twoColumnDetail('larafire:ipblock {ip}', 'Block an IP (--hours=, --reason=, --force)');
        $this->components->twoColumnDetail('larafire:ipunblock {ip}', 'Remove an IP from the blocklist');
        $this->components->twoColumnDetail('larafire:ipsearch {ip}', 'Is an IP allowed, blocked or not listed?');
        $this->components->twoColumnDetail('larafire:topips', 'Top 20 IPs by blocked requests (--limit=, --days=)');
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Install options</>');
        $this->components->twoColumnDetail('--flavor=', 'auto | laravel | go | rust');
        $this->components->twoColumnDetail('--frontend=', 'auto | blade | vue | react | api');
        $this->components->twoColumnDetail('--locales=', 'Admin language, e.g. bn or zh-CN (20 languages; change later in Settings)');
        $this->components->twoColumnDetail('--no-migrate', 'Skip migrations');
        $this->components->twoColumnDetail('--skip-foundation', 'Skip Modules/Firewall bridge');
        $this->components->twoColumnDetail('--force', 'Overwrite published files / stubs');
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
        $this->components->twoColumnDetail('Enabled', app(\Larafire\Services\FirewallConfig::class)->enabled() ? 'yes' : 'no');
        $this->components->twoColumnDetail('Runtime flavor', (string) config('firewall.runtime.flavor', 'auto'));
        $this->components->twoColumnDetail('Resolved engine', $runtime->engine()->label());
        $this->components->twoColumnDetail('Frontend stack', (string) config('firewall.frontend.stack', 'auto'));
        $this->components->twoColumnDetail('Detected frontend', $frontends->resolve()->label());
        $this->components->twoColumnDetail('Admin prefix', '/'.trim((string) config('firewall.route_prefix', 'admin'), '/').'/firewall');
        $this->components->twoColumnDetail('Middleware groups', implode(', ', (array) config('firewall.middleware_groups', [])));
        $this->components->twoColumnDetail('Auto-attach', config('firewall.auto_attach_middleware', true) ? 'yes' : 'no');
        $this->components->twoColumnDetail('Native binary', $runtime->binaryPath() ?: '—');
        $this->components->twoColumnDetail('Foundation', $foundation->present() ? 'detected' : 'not present');
        $this->components->twoColumnDetail('Modules/Firewall', is_dir($foundation->firewallModulePath()) ? 'present' : '—');
        $ui = app(UiLayout::class);
        $this->components->twoColumnDetail('UI layout', $ui->configured().' → '.$ui->driver());
        $this->components->twoColumnDetail('Host components', $ui->deferComponentsToHost() ? 'yes (theme owns x-page-header…)' : 'package');
        $this->components->twoColumnDetail(
            'Languages',
            implode(', ', (array) config('firewall.languages.available', ['en']))
            .' (default: '.(string) config('firewall.languages.default', 'en').')'
        );
        $this->newLine();

        $this->line('<fg=cyan;options=bold>Quick start</>');
        $this->components->bulletList([
            'php artisan larafire:install',
            'FIREWALL_UI_LAYOUT=auto inherits Foundation / host chrome (or set a Blade layout view)',
            'Foundation apps: install auto-creates Modules/Firewall menu + permissions bridge',
            'Protects middleware groups from FIREWALL_MIDDLEWARE_GROUPS (default: web,mobile,api)',
            'See docs/foundation.md for sidebar + Spatie seeding details',
            'php artisan larafire:uninstall   # when removing',
        ]);

        return self::SUCCESS;
    }
}
