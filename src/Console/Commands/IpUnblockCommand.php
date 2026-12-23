<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Console\Commands\Concerns\HandlesFirewallIps;
use Larafire\Models\FirewallIp;
use Larafire\Services\FirewallService;

class IpUnblockCommand extends Command
{
    use Concerns\RespectsCliMode;
    use HandlesFirewallIps;

    protected $signature = 'larafire:ipunblock
                            {ip : IPv4 or IPv6 address to remove from the blocklist}';

    protected $description = 'Remove an IP from the blocklist (manual blocks and auto-blocks)';

    public function handle(FirewallService $firewall): int
    {
        if (($ip = $this->ipArgument()) === null) {
            return self::INVALID;
        }

        $entries = FirewallIp::query()->blacklist()->where('ip', $ip)->get();

        if ($entries->isEmpty()) {
            $this->components->info($ip.' is not on the blocklist. Nothing to do.');

            return self::SUCCESS;
        }

        foreach ($entries as $entry) {
            $this->components->twoColumnDetail('Removing block', $this->describeBlock($entry));
            $entry->delete();
        }

        $firewall->clearIpCache($ip);

        $this->components->info($ip.' unblocked. It is inspected by the firewall rules like any other visitor again.');

        return self::SUCCESS;
    }
}
