<?php

namespace Larafire\Http\Requests;

use Larafire\Support\FirewallAccess;

class UpdateFirewallRuleRequest extends FirewallRuleRequest
{
    public function authorize(): bool
    {
        return FirewallAccess::check($this->user(), 'Edit Firewall Rule');
    }
}
