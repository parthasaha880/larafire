<?php

namespace Larafire\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Larafire\Models\FirewallIp;
use Larafire\Support\FirewallAccess;

class FirewallIpPolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return FirewallAccess::check($user, 'View Firewall IPs');
    }

    public function view(Authenticatable $user, FirewallIp $firewallIp): bool
    {
        return FirewallAccess::check($user, 'View Firewall IPs');
    }

    public function create(Authenticatable $user): bool
    {
        return FirewallAccess::check($user, 'Create Firewall IP');
    }

    public function update(Authenticatable $user, FirewallIp $firewallIp): bool
    {
        return FirewallAccess::check($user, 'Edit Firewall IP') && \Larafire\Support\Tenancy::canChange($firewallIp);
    }

    public function delete(Authenticatable $user, FirewallIp $firewallIp): bool
    {
        return FirewallAccess::check($user, 'Delete Firewall IP') && \Larafire\Support\Tenancy::canChange($firewallIp);
    }
}
