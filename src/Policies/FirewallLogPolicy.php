<?php

namespace Larafire\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Larafire\Models\FirewallLog;
use Larafire\Support\FirewallAccess;

class FirewallLogPolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return FirewallAccess::check($user, 'View Firewall Logs');
    }

    public function view(Authenticatable $user, FirewallLog $firewallLog): bool
    {
        return FirewallAccess::check($user, 'View Firewall Logs');
    }

    public function delete(Authenticatable $user, FirewallLog $firewallLog): bool
    {
        return FirewallAccess::check($user, 'Delete Firewall Logs');
    }

    /** Change an incident's status, mark false positives (until the new permission is seeded, log deleters may). */
    public function manage(Authenticatable $user, ?FirewallLog $firewallLog = null): bool
    {
        return FirewallAccess::checkAny($user, ['Manage Firewall Incidents', 'Delete Firewall Logs']);
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return FirewallAccess::check($user, 'Delete Firewall Logs');
    }
}
