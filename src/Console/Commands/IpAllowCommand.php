<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Console\Commands\Concerns\HandlesFirewallIps;
use Larafire\Models\FirewallIp;
use Larafire\Services\FirewallService;

class IpAllowCommand extends Command
{
    use Concerns\RespectsCliMode;
    use HandlesFirewallIps;

    protected $signature = 'larafire:ipallow
                            {ip : IPv4 or IPv6 address, or a CIDR range such as 203.0.113.0/24, to whitelist}
                            {--hours= : Whitelist for this many hours only (default: always); afterwards the IP is checked like any visitor}
                            {--reason= : Why it is trusted (shown on the IP lists page)}';

    protected $description = 'Whitelist an IP: it skips every firewall rule (any block on it is lifted)';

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

        $reason = trim((string) $this->option('reason')) ?: 'Allowed from the command line';
        $until = $hours !== null ? now()->addHours((int) $hours) : null;

        $entry = FirewallIp::query()->updateOrCreate(
            ['ip' => $ip, 'type' => FirewallIp::TYPE_WHITELIST],
            ['reason' => $reason, 'blocked_until' => $until, 'is_manual' => true],
        );

        // A whitelisted IP is never blocked, so a leftover block entry would only confuse the IP lists page.
        // One by one so each removal is written to the IP history.
        $unblocked = 0;
        foreach (FirewallIp::query()->blacklist()->where('ip', $ip)->get() as $block) {
            $unblocked += (int) $block->delete();
        }

        $firewall->clearIpCache($ip);

        $this->components->info($ip.($entry->wasRecentlyCreated ? ' whitelisted.' : ' was already whitelisted; reason updated.'));

        if ($unblocked > 0) {
            $this->components->twoColumnDetail('Block removed', $unblocked.' blacklist entr'.($unblocked === 1 ? 'y' : 'ies'));
        }

        $this->components->twoColumnDetail('Whitelisted', $until === null
            ? 'always'
            : 'until '.$until->format('M j, Y g:i A').' ('.$until->diffForHumans(['parts' => 2]).'), then checked like any visitor');
        $this->components->twoColumnDetail('Reason', $reason);
        $this->components->warn('Whitelisted IPs skip every rule. Only allow addresses you control.');

        return self::SUCCESS;
    }
}
