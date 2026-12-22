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
        // Multi-tenant: a tenant's admin changes only that tenant's rules, not the shared ones.
        return FirewallAccess::check($user, 'Edit Firewall Rule') && \Larafire\Support\Tenancy::canChange($firewallRule);
    }

    public function delete(Authenticatable $user, FirewallRule $firewallRule): bool
    {
        return FirewallAccess::check($user, 'Delete Firewall Rule') && \Larafire\Support\Tenancy::canChange($firewallRule);
    }

    public function generateDefaults(Authenticatable $user): bool
    {
        // Defaults, the Core Rule Set and rule feeds are shared: the central admin's.
        return FirewallAccess::check($user, 'Generate Firewall Rules') && \Larafire\Support\Tenancy::current() === null;
    }
}
