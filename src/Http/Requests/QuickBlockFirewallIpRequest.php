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
            'ip' => ['required', 'string', 'max:45', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! \Larafire\Support\Security\IpRangeSet::isIpOrRange(trim((string) $value))) {
                    $fail(larafire_t('Enter a valid IPv4 or IPv6 address, or a range such as 203.0.113.0/24.'));
                }
            }],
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
            'ip.required' => larafire_t('An IP address is required.'),
        ];
    }
}
