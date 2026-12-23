<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Models\FirewallIp;
use Larafire\Services\FirewallService;

class IpUnallowCommand extends Command
{
    use Concerns\HandlesFirewallIps;
    use Concerns\RespectsCliMode;

    protected $signature = 'larafire:ipunallow
                            {ip : IPv4 or IPv6 address, or CIDR range, to take off the whitelist}';

    protected $description = 'Remove an IP from the whitelist, so the firewall checks it again';

    public function handle(FirewallService $firewall): int
    {
        if (($ip = $this->ipArgument()) === null) {
            return self::INVALID;
        }

        $entries = FirewallIp::query()->whitelist()->where('ip', $ip)->get();

        if ($entries->isEmpty()) {
            $this->components->info($ip.' is not on the whitelist. Nothing to do.');
        }

        foreach ($entries as $entry) {
            $entry->delete();
        }

        $firewall->clearIpCache($ip);

        if ($this->inConfigWhitelist($ip)) {
            $this->components->warn($ip.' is also in FIREWALL_WHITELIST in .env, so it stays allowed until you remove it there.');
        } elseif ($entries->isNotEmpty()) {
            $this->components->info($ip.' removed from the whitelist. The firewall rules check it again.');
        }

        return self::SUCCESS;
    }
}
