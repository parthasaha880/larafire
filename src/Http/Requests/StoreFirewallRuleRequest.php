<?php

namespace Larafire\Http\Requests;

use Larafire\Support\FirewallAccess;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Larafire\Models\FirewallRule;

class StoreFirewallRuleRequest extends FormRequest
{
    use \Larafire\Http\Requests\Concerns\ValidatesRuleChannels;

    public function authorize(): bool
    {
        return FirewallAccess::check($this->user(), 'Create Firewall Rule');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $groups = array_keys((array) config('firewall.rule_labels', []));

        return [
            'group' => ['required', 'string', Rule::in($groups)],
            'name' => ['required', 'string', 'max:255'],
            'action' => ['required', Rule::in([FirewallRule::ACTION_BLOCK, FirewallRule::ACTION_ALLOW])],
            'match_type' => ['required', Rule::in([
                FirewallRule::MATCH_REGEX,
                FirewallRule::MATCH_CONTAINS,
                FirewallRule::MATCH_WILDCARD,
            ])],
            'pattern' => ['required', 'string', 'max:1000'],
            'is_enabled' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ] + $this->channelRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'group.required' => larafire_t('Select a rule group.'),
            'group.in' => larafire_t('Invalid rule group.'),
            'name.required' => larafire_t('A rule name is required.'),
            'pattern.required' => larafire_t('A pattern or value is required.'),
            ...$this->channelMessages(),
            'match_type.in' => larafire_t('Match type must be regex, contains, or wildcard.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_enabled' => $this->boolean('is_enabled'),
        ]);
        $this->prepareChannels();
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->input('match_type') !== FirewallRule::MATCH_REGEX) {
                return;
            }

            $pattern = (string) $this->input('pattern');

            if (@preg_match($pattern, '') === false) {
                $validator->errors()->add('pattern', 'Invalid regular expression.');
            }
        });
    }
}
