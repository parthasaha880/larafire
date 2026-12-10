<?php

namespace Larafire\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Larafire\Models\FirewallRule;
use Larafire\Support\FirewallAccess;

class FirewallRulePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return FirewallAccess::check($user, 'View Firewall Rules');
    }

    public function view(Authenticatable $user, FirewallRule $firewallRule): bool
    {
        return FirewallAccess::check($user, 'View Firewall Rules');
    }

    public function create(Authenticatable $user): bool
    {
        return FirewallAccess::check($user, 'Create Firewall Rule');
    }

    public function update(Authenticatable $user, FirewallRule $firewallRule): bool
    {
        return FirewallAccess::check($user, 'Edit Firewall Rule');
    }

    public function delete(Authenticatable $user, FirewallRule $firewallRule): bool
    {
        return FirewallAccess::check($user, 'Delete Firewall Rule');
    }

    public function generateDefaults(Authenticatable $user): bool
    {
        return FirewallAccess::check($user, 'Generate Firewall Rules');
    }
}
