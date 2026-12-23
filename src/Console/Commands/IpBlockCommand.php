<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Console\Commands\Concerns\HandlesFirewallIps;
use Larafire\Models\FirewallIp;
use Larafire\Services\FirewallService;

class IpBlockCommand extends Command
{
    use Concerns\RespectsCliMode;
    use HandlesFirewallIps;

    protected $signature = 'larafire:ipblock
                            {ip : IPv4 or IPv6 address, or a CIDR range such as 203.0.113.0/24, to block}
                            {--hours= : Block for this many hours (default: permanently)}
                            {--reason= : Why it is blocked (shown on the IP lists page)}
                            {--force : Also remove the IP from the whitelist if it is on it}';

    protected $description = 'Add an IP to the blocklist (every request from it gets the block response)';

    public function handle(FirewallService $firewall): int
    {
        if (($ip = $this->ipArgument()) === null) {
            return self::INVALID;
        }

        $hours = $this->option('hours');

        if ($hours !== null && (! ctype_digit((string) $hours) || (int) $hours < 1)) {
            $this->components->error('--hours must be a whole number of hours, 1 or more.');

            return self::INVALID;
        }

        if ($this->inConfigWhitelist($ip)) {
            $this->components->error($ip.' is in FIREWALL_WHITELIST in .env, so it is always allowed. Remove it there first.');

            return self::FAILURE;
        }

        if ($firewall->isWhitelisted($ip)) {
            if (! $this->option('force')) {
                $this->components->error($ip.' is whitelisted, so a block would have no effect. Use --force to remove it from the whitelist and block it.');

                return self::FAILURE;
            }

            FirewallIp::query()->whitelist()->where('ip', $ip)->get()->each->delete(); // each one logged in the IP history
            $this->components->twoColumnDetail('Whitelist', 'removed');
        }

        $reason = trim((string) $this->option('reason')) ?: 'Blocked from the command line';
        $until = $hours !== null ? now()->addHours((int) $hours) : null;

        $entry = FirewallIp::query()->updateOrCreate(
            ['ip' => $ip, 'type' => FirewallIp::TYPE_BLACKLIST],
            ['reason' => $reason, 'blocked_until' => $until, 'is_manual' => true],
        );

        $firewall->clearIpCache($ip);

        $this->components->info($ip.' blocked '.$this->describeBlock($entry).'.');

        return self::SUCCESS;
    }
}
