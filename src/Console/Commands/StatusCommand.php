<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Console\Commands\Concerns\ControlsFirewallSwitch;
use Larafire\Services\DashboardSummary;
use Larafire\Services\FirewallConfig;
use Larafire\Support\LarafireVersion;
use Larafire\Support\LegacyFirewallModule;
use Larafire\Support\RuntimeManager;

class StatusCommand extends Command
{
    use Concerns\RespectsCliMode;
    use ControlsFirewallSwitch;

    protected $signature = 'larafire:status
                            {--json : Print the status as JSON (for scripts and monitoring)}';

    protected $description = 'Show whether the firewall is running, and how it is set up';

    public function handle(FirewallConfig $config, DashboardSummary $summary, RuntimeManager $runtime): int
    {
        if (! $this->settingsReady()) {
            return self::FAILURE;
        }

        try {
            $dormant = LegacyFirewallModule::isActive();
        } catch (\Throwable) {
            $dormant = false;
        }

        $running = $this->firewallEnabled();
        $stats = $summary->stats();

        $status = [
            'running' => $running && ! $dormant,
            'switch' => $running ? 'on' : 'off',
            'switch_source' => $this->switchSource(),
            'env_enabled' => $this->envSwitch(),
            'dormant' => $dormant,
            'version' => LarafireVersion::current(),
            'profile' => $config->profile(),
            'engine' => $runtime->engine()->value,
            'middleware_groups' => array_values((array) config('firewall.middleware_groups', [])),
            'active_rules' => $stats['active_rules'],
            'detectable_rules' => $stats['detectable_rules'],
            'blocked_ips' => $stats['blacklist'],
            'whitelisted_ips' => $stats['whitelist'],
            'attacks_today' => $stats['logs_today'],
            'attacks_last_hour' => $stats['logs_hour'],
        ];

        if ($this->option('json')) {
            $this->line((string) json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('  <options=bold>LaraFire v'.$status['version'].'</>');
        $this->newLine();

        $state = match (true) {
            $dormant => '<fg=yellow;options=bold>DORMANT</> <fg=gray>(old Modules/Firewall module active)</>',
            $running => '<fg=green;options=bold>RUNNING</>',
            default => '<fg=red;options=bold>STOPPED</>',
        };

        $this->components->twoColumnDetail('Status', $state);
        $this->components->twoColumnDetail(
            'Master switch',
            ($running ? 'on' : 'off').' <fg=gray>(set in '.($status['switch_source'] === 'settings' ? 'Settings / larafire:start|stop' : '.env FIREWALL_ENABLED').')</>'
        );

        if ($status['switch_source'] === 'settings' && $status['env_enabled'] !== $running) {
            $this->components->twoColumnDetail('FIREWALL_ENABLED', ($status['env_enabled'] ? 'true' : 'false').' <fg=gray>(overridden by the switch)</>');
        }

        $this->components->twoColumnDetail('Protection profile', ucfirst($status['profile']));
        $this->components->twoColumnDetail('Engine', $runtime->engine()->label());
        $this->components->twoColumnDetail('Protected groups', implode(', ', $status['middleware_groups']) ?: '—');
        $this->components->twoColumnDetail('Active rules', $status['active_rules'].' of '.$status['detectable_rules']);
        $this->components->twoColumnDetail('Blocked IPs', number_format($status['blocked_ips']).' <fg=gray>('.number_format($status['whitelisted_ips']).' whitelisted)</>');
        $this->components->twoColumnDetail('Attacks today', number_format($status['attacks_today']).' <fg=gray>('.number_format($status['attacks_last_hour']).' last hour)</>');
        $this->newLine();

        if ($dormant) {
            $this->warnIfDormant();
        } elseif (! $running) {
            $this->line('  Start it with <options=bold>php artisan larafire:start</>.');
            $this->newLine();
        }

        return self::SUCCESS;
    }
}
