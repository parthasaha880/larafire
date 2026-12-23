<?php

namespace Larafire\Http\Requests;

/**
 * A rule sent to the management API (POST /rules, PUT /rules/{id}): the same checks as the rule
 * form. AuthenticateFirewallApi has already checked the token and its permission.
 *
 * Differences from the form: is_enabled defaults to true, and a non-empty "channels" list
 * limits the rule to those channels without needing channel_scope.
 */
class ApiFirewallRuleRequest extends FirewallRuleRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('is_enabled')) {
            $this->merge(['is_enabled' => true]);
        }

        if (! $this->has('channel_scope') && array_filter((array) $this->input('channels', [])) !== []) {
            $this->merge(['channel_scope' => 'selected']);
        }

        parent::prepareForValidation();
    }
}
