<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Console\Commands\Concerns\HandlesFirewallIps;
use Larafire\Models\FirewallIp;
use Larafire\Services\FirewallService;

class IpAllowCommand extends Command
{
    use HandlesFirewallIps;

    protected $signature = 'larafire:ipallow
                            {ip : IPv4 or IPv6 address to whitelist}
                            {--reason= : Why it is trusted (shown on the IP lists page)}';

    protected $description = 'Whitelist an IP: it skips every firewall rule (any block on it is lifted)';

    public function handle(FirewallService $firewall): int
    {
        if (($ip = $this->ipArgument()) === null) {
            return self::INVALID;
        }

        $reason = trim((string) $this->option('reason')) ?: 'Allowed from the command line';

        $entry = FirewallIp::query()->updateOrCreate(
            ['ip' => $ip, 'type' => FirewallIp::TYPE_WHITELIST],
            ['reason' => $reason, 'blocked_until' => null, 'is_manual' => true],
        );

        // A whitelisted IP is never blocked, so a leftover block entry would only confuse the IP lists page.
        $unblocked = FirewallIp::query()->blacklist()->where('ip', $ip)->delete();

        $firewall->clearIpCache($ip);

        $this->components->info($ip.($entry->wasRecentlyCreated ? ' whitelisted.' : ' was already whitelisted; reason updated.'));

        if ($unblocked > 0) {
            $this->components->twoColumnDetail('Block removed', $unblocked.' blacklist entr'.($unblocked === 1 ? 'y' : 'ies'));
        }

        $this->components->twoColumnDetail('Reason', $reason);
        $this->components->warn('Whitelisted IPs skip every rule. Only allow addresses you control.');

        return self::SUCCESS;
    }
}
