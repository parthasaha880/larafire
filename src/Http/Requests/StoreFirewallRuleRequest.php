<?php

namespace Larafire\Http\Requests;

use Larafire\Support\FirewallAccess;

class StoreFirewallRuleRequest extends FirewallRuleRequest
{
    public function authorize(): bool
    {
        return FirewallAccess::check($this->user(), 'Create Firewall Rule');
    }
}
