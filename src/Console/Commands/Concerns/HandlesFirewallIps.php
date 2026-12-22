<?php

namespace Larafire\Console\Commands\Concerns;

use Larafire\Models\FirewallIp;
use Larafire\Services\FirewallConfig;

trait HandlesFirewallIps
{
    /**
     * The `ip` argument, checked: LaraFire matches exact IPv4/IPv6 addresses (no ranges).
     */
    protected function ipArgument(): ?string
    {
        $ip = trim((string) $this->argument('ip'));

        if (! \Larafire\Support\Security\IpRangeSet::isIpOrRange($ip)) {
            $this->components->error('"'.$ip.'" is not a valid IPv4 or IPv6 address or CIDR range (203.0.113.0/24).');

            return null;
        }

        return $ip;
    }

    /** IPs from FIREWALL_WHITELIST in .env: always allowed, and not editable from here. */
    protected function inConfigWhitelist(string $ip): bool
    {
        return in_array($ip, app(FirewallConfig::class)->configWhitelist(), true);
    }

    protected function describeBlock(FirewallIp $entry): string
    {
        $until = $entry->blocked_until === null
            ? 'permanently'
            : ($entry->isExpired()
                ? 'expired '.$entry->blocked_until->diffForHumans()
                : 'until '.$entry->blocked_until->format('M j, Y g:i A').' ('.$entry->blocked_until->diffForHumans(['parts' => 2]).')');

        return $until.' · '.($entry->is_manual ? 'manual' : 'auto-block').($entry->reason ? ' · '.$entry->reason : '');
    }
}
