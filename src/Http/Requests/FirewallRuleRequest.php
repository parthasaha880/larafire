<?php

namespace Larafire\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Larafire\Models\FirewallRule;
use Larafire\Support\FirewallSchema;
use Larafire\Support\RuleConditions;

/**
 * Shared validation of the rule form (create and edit).
 *
 * Pattern rules feed a built-in check (group sqli, xss, …) and block or allow. Custom rules
 * (group "custom") have conditions instead of a pattern and any of the custom actions.
 */
abstract class FirewallRuleRequest extends FormRequest
{
    use Concerns\ValidatesRuleChannels {
        ruleData as private channelRuleData;
    }

    /**
     * Groups the form accepts: those a check reads, plus any older group in config/firewall.php.
     *
     * @return list<string>
     */
    public static function groups(): array
    {
        return array_values(array_unique(array_merge(FirewallRule::RULE_GROUPS, array_keys((array) config('firewall.rule_labels', [])))));
    }

    protected function isCustom(): bool
    {
        return $this->input('group') === FirewallRule::GROUP_CUSTOM;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $custom = $this->isCustom();

        return [
            'group' => ['required', 'string', Rule::in(self::groups())],
            'name' => ['required', 'string', 'max:255'],
            'action' => ['required', Rule::in($custom ? FirewallRule::CUSTOM_ACTIONS : [FirewallRule::ACTION_BLOCK, FirewallRule::ACTION_ALLOW])],
            'match_type' => [$custom ? 'nullable' : 'required', Rule::in([
                FirewallRule::MATCH_REGEX,
                FirewallRule::MATCH_CONTAINS,
                FirewallRule::MATCH_WILDCARD,
            ])],
            'pattern' => [$custom ? 'nullable' : 'required', 'string', 'max:1000'],
            'is_enabled' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'description' => ['nullable', 'string', 'max:1000'],
            'severity' => ['nullable', Rule::in(FirewallRule::SEVERITIES)],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:now', ...($this->filled('starts_at') ? ['after:starts_at'] : [])],
            'conditions' => ['nullable', 'array'],
            'options' => ['nullable', 'array'],
            'options.limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'options.window' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'options.ban_minutes' => ['nullable', 'integer', 'min:1', 'max:525600'],
            'options.score' => ['nullable', 'integer', 'min:1', 'max:100'],
            'options.skip' => ['nullable', 'array'],
            'options.skip.*' => ['string', 'max:40'],
            'options.skip_inputs' => ['nullable', 'string', 'max:500'],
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
            'expires_at.after' => larafire_t('The end time must be in the future and after the start time.'),
            ...$this->channelMessages(),
            'match_type.in' => larafire_t('Match type must be regex, contains, or wildcard.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_enabled' => $this->boolean('is_enabled'),
            'starts_at' => $this->filled('starts_at') ? $this->input('starts_at') : null,
            'expires_at' => $this->filled('expires_at') ? $this->input('expires_at') : null,
            'severity' => $this->filled('severity') ? $this->input('severity') : null,
        ]);
        $this->prepareChannels();
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->isCustom()) {
                foreach (RuleConditions::errors(RuleConditions::normalize($this->input('conditions'))) as $error) {
                    $validator->errors()->add('conditions', $error);
                }

                if (! FirewallSchema::ready()) {
                    $validator->errors()->add('group', larafire_t('Run php artisan migrate first: custom rules need the new database columns.'));
                }

                return;
            }

            if ($this->input('match_type') !== FirewallRule::MATCH_REGEX) {
                return;
            }

            if (@preg_match((string) $this->input('pattern'), '') === false) {
                $validator->errors()->add('pattern', larafire_t('Invalid regular expression.'));
            }
        });
    }

    /**
     * The values to save.
     *
     * @return array<string, mixed>
     */
    public function ruleData(): array
    {
        $data = $this->channelRuleData();
        $engine = FirewallSchema::ready();

        if ($this->isCustom()) {
            $conditions = RuleConditions::normalize($data['conditions'] ?? []);
            $data['conditions'] = $conditions;
            $data['pattern'] = RuleConditions::summary($conditions);
            $data['match_type'] = 'conditions';
            $data['options'] = $this->customOptions((string) $data['action'], (array) ($data['options'] ?? []));
        } else {
            $data['conditions'] = null;
            $data['options'] = null;
        }

        if (! $engine) {
            unset($data['conditions'], $data['options'], $data['severity'], $data['starts_at'], $data['expires_at'], $data['description']);
        }

        return $data;
    }

    /**
     * Only the options the action uses.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function customOptions(string $action, array $options): array
    {
        return match ($action) {
            FirewallRule::ACTION_RATE_LIMIT => [
                'limit' => max(1, (int) ($options['limit'] ?? 60)),
                'window' => max(1, (int) ($options['window'] ?? 60)),
            ],
            FirewallRule::ACTION_BAN => ['ban_minutes' => max(1, (int) ($options['ban_minutes'] ?? 60))],
            FirewallRule::ACTION_SCORE => ['score' => max(1, min(100, (int) ($options['score'] ?? 5)))],
            FirewallRule::ACTION_ALLOW => array_filter([
                'skip' => \Larafire\Support\FirewallSkips::normalize((array) ($options['skip'] ?? [])),
                'skip_inputs' => RuleConditions::list((string) ($options['skip_inputs'] ?? '')) ?: null,
            ], static fn ($v): bool => $v !== null),
            default => [],
        };
    }
}
