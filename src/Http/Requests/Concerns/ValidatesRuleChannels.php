<?php

namespace Larafire\Http\Requests\Concerns;

use Illuminate\Validation\Rule;
use Larafire\Models\FirewallRule;
use Larafire\Services\FirewallConfig;

/**
 * "channel_scope" = all | selected, plus channels[] when selected. Stored as channels:
 * NULL for every channel, or the chosen names.
 */
trait ValidatesRuleChannels
{
    /**
     * @return array<string, mixed>
     */
    protected function channelRules(): array
    {
        $known = app(FirewallConfig::class)->channelNames();
        $rule = $this->route('rule');

        if ($rule instanceof FirewallRule) {
            $known = array_merge($known, (array) $rule->channelList());
        }

        return [
            'channel_scope' => ['required', Rule::in(['all', 'selected'])],
            'channels' => ['nullable', 'array', 'required_if:channel_scope,selected'],
            'channels.*' => ['string', Rule::in(array_values(array_unique($known)))],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function channelMessages(): array
    {
        return [
            'channels.required_if' => larafire_t('Pick at least one channel, or choose "All channels".'),
            'channels.*.in' => larafire_t('Unknown channel.'),
        ];
    }

    protected function prepareChannels(): void
    {
        $scope = $this->input('channel_scope', 'all') === 'selected' ? 'selected' : 'all';
        $channels = array_values(array_unique(array_filter(array_map(
            static fn ($c): string => strtolower(trim((string) $c)),
            (array) $this->input('channels', [])
        ))));

        $this->merge([
            'channel_scope' => $scope,
            'channels' => $scope === 'all' || $channels === [] ? null : $channels,
        ]);
    }

    /**
     * validated() without the form-only channel_scope field.
     *
     * @return array<string, mixed>
     */
    public function ruleData(): array
    {
        $data = $this->validated();
        unset($data['channel_scope']);
        $data['channels'] = $data['channels'] ?? null;

        return $data;
    }
}
