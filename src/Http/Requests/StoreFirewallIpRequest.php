<?php

namespace Larafire\Http\Requests;

use Larafire\Support\FirewallAccess;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Larafire\Models\FirewallIp;

class StoreFirewallIpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FirewallAccess::check($this->user(), 'Create Firewall IP');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ip' => ['required', 'ip', 'max:45'],
            'type' => ['required', Rule::in([FirewallIp::TYPE_BLACKLIST, FirewallIp::TYPE_WHITELIST])],
            'reason' => ['nullable', 'string', 'max:255'],
            'blocked_until' => ['nullable', 'date', 'after:now'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ip.required' => larafire_t('An IP address is required.'),
            'ip.ip' => larafire_t('Enter a valid IPv4 or IPv6 address.'),
            'type.required' => larafire_t('Select blacklist or whitelist.'),
            'type.in' => larafire_t('Type must be blacklist or whitelist.'),
            'blocked_until.after' => larafire_t('The "until" date must be in the future.'),
        ];
    }
}
