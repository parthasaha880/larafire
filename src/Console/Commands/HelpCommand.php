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

        $modes = \Larafire\Support\LarafireModes::current();
        $this->line('<fg=cyan;options=bold>Mode</>');
        $this->components->twoColumnDetail('Current', \Larafire\Support\LarafireModes::label($modes)
            .' (GUI '.($modes['gui'] ? 'on' : 'off').', CLI '.($modes['cli'] ? 'on' : 'off').')');
        if (! $modes['cli']) {
            $this->components->warn('CLI mode is off: the management commands below refuse to run. Turn it on: php artisan larafire:mode cli --enable');
        }
        $this->newLine();

        foreach ([
            'Setup & modes' => [
                ['larafire:install', 'Install (both modes; --gui or --cli for one)'],
                ['larafire:mode gui|cli|both', 'Switch mode (--enable / --disable change one mode)'],
                ['larafire:mode:status', 'Is GUI mode and CLI mode on? (--json)'],
                ['larafire:update', 'Check for and install updates (--check, --force, --rollback)'],
                ['larafire:uninstall', 'Remove LaraFire (--keep-data, --keep-config)'],
                ['larafire:menu', 'Add Firewall to your app\'s menu (--install, --remove)'],
                ['larafire:help', 'Show this help'],
            ],
            'Firewall' => [
                ['larafire:status', 'Running? Switch, profile, rules, counts (--json)'],
                ['larafire:start / stop / restart', 'Turn the firewall on or off; restart clears the caches'],
                ['larafire:lockdown on|off|status', 'Emergency lockdown (--minutes=, --reason=, --challenge)'],
                ['larafire:dashboard', 'Dashboard summary + Firewall Health (--json)'],
                ['larafire:settings', 'Show settings; get <key>; set <key> <value>'],
                ['larafire:mcp', 'MCP server over stdio for AI assistants on this server'],
            ],
            'Attack logs & reports' => [
                ['larafire:logs', 'list, show, status, export, delete, clear (--ip=, --level=, --days=, --json)'],
                ['larafire:topips', 'Top IPs by blocked requests (--limit=, --days=)'],
                ['larafire:report', 'send, html, pdf or style (--days=, --format=, --style=, --to=, --path=)'],
                ['firewall:send-report', 'Email the report (--scheduled for cron)'],
                ['larafire:prune', 'Delete old attack logs (--days=, --dry-run)'],
            ],
            'IP lists' => [
                ['larafire:iplist', 'Blocked and whitelisted IPs (--type=, --search=, --expired, --json)'],
                ['larafire:ipblock {ip}', 'Block an IP or range (--hours=, --reason=, --force)'],
                ['larafire:ipunblock {ip}', 'Remove an IP from the blocklist'],
                ['larafire:ipallow {ip}', 'Whitelist an IP (--hours=, --reason=)'],
                ['larafire:ipunallow {ip}', 'Remove an IP from the whitelist'],
                ['larafire:ipsearch {ip}', 'Is an IP allowed, blocked or not listed?'],
            ],
            'Rules & threat data' => [
                ['larafire:rules', 'list, export, import, enable, disable, update'],
                ['larafire:crs', 'OWASP Core Rule Set: status, update, import, paranoia, mode, remove'],
                ['larafire:feeds', 'Download the threat feeds (--status, --force)'],
            ],
            'Data & audit' => [
                ['larafire:backup create|restore', 'Back up or restore settings, rules and IP lists'],
                ['larafire:audit', 'Show the audit log (--verify)'],
                ['larafire:loadfakedata / removefakedata', 'Load or remove demo data'],
            ],
        ] as $group => $commands) {
            $this->line('<fg=cyan;options=bold>'.$group.'</>');
            foreach ($commands as [$command, $what]) {
                $this->components->twoColumnDetail($command, $what);
            }
            $this->newLine();
        }

        $this->line('<fg=cyan;options=bold>Install options</>');
        $this->components->twoColumnDetail('--flavor=', 'auto | laravel | go | rust');
        $this->components->twoColumnDetail('--frontend=', 'auto | blade | vue | react | api');
        $this->components->twoColumnDetail('--locales=', 'Admin language, e.g. bn or zh-CN (20 languages; change later in Settings)');
        $this->components->twoColumnDetail('--no-migrate', 'Skip migrations');
        $this->components->twoColumnDetail('--skip-foundation', 'Skip Modules/Firewall bridge');
        $this->components->twoColumnDetail('--gui', 'GUI mode only (admin pages; management commands off)');
        $this->components->twoColumnDetail('--cli', 'CLI mode only (artisan commands; admin pages off)');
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
