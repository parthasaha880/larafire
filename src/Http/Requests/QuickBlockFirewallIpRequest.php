<?php

namespace Larafire\Http\Requests;

use Larafire\Support\FirewallAccess;

use Illuminate\Foundation\Http\FormRequest;

class QuickBlockFirewallIpRequest extends FormRequest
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
            'reason' => ['nullable', 'string', 'max:255'],
            'hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ip.required' => 'An IP address is required.',
            'ip.ip' => 'Enter a valid IPv4 or IPv6 address.',
        ];
    }
}
