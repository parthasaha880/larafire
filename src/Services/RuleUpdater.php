<?php

namespace Larafire\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallRule;
use Larafire\Models\FirewallSetting;
use Larafire\Services\Crs\CrsImporter;
use Larafire\Support\FirewallSchema;
use Larafire\Support\RuleConditions;
use RuntimeException;

/**
 * Rules that come from somewhere else and stay up to date: the OWASP Core Rule Set and a rule feed
 * (a URL serving a LaraFire rules export, e.g. one site sharing its rules with the others).
 *
 * A sync matches rules by their source and source id: new rules are added, changed ones updated,
 * rules the source dropped are turned off (not deleted). A rule the admin turned off stays off, and
 * its schedule, channels and sort order are kept. Each sync writes one audit entry.
 */
final class RuleUpdater
{
    public const SETTING = 'rule_updates';

    public const FEED = 'feed';

    public const FREQUENCIES = ['daily', 'weekly'];

    /**
     * Saved settings with defaults (the feed secret still encrypted).
     *
     * @return array{crs: bool, feed_url: string, feed_secret: string, frequency: string, last: array<string, mixed>}
     */
    public function settings(): array
    {
        $saved = (array) FirewallSetting::getValue(self::SETTING, []);

        return [
            'crs' => (bool) ($saved['crs'] ?? config('firewall.rule_updates.crs', false)),
            'feed_url' => (string) ($saved['feed_url'] ?? config('firewall.rule_updates.feed_url', '')),
            'feed_secret' => (string) ($saved['feed_secret'] ?? config('firewall.rule_updates.feed_secret', '')),
            'frequency' => in_array($saved['frequency'] ?? null, self::FREQUENCIES, true) ? $saved['frequency'] : 'daily',
            'last' => (array) ($saved['last'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        FirewallSetting::putValue(self::SETTING, array_merge(
            (array) FirewallSetting::getValue(self::SETTING, []),
            $values,
        ));
    }

    /**
     * Run the updates that are switched on (the daily command). Each source reports on its own.
     *
     * @return array<string, array{ok: bool, message: string}>
     */
    public function run(bool $force = false): array
    {
        $settings = $this->settings();
        $results = [];

        if ($settings['frequency'] === 'weekly' && ! $force && isset($settings['last']['at'])
            && now()->subDays(6)->lt(\Illuminate\Support\Carbon::parse((string) $settings['last']['at']))) {
            return ['skipped' => ['ok' => true, 'message' => 'Checked less than a week ago.']];
        }

        if ($settings['crs']) {
            $results['crs'] = $this->attempt(fn (): string => app(CrsImporter::class)->update($force)['message']);
        }

        if ($settings['feed_url'] !== '') {
            $results['feed'] = $this->attempt(fn (): string => $this->pullFeed()['message']);
        }

        if ($results !== []) {
            $this->save(['last' => ['at' => now()->toIso8601String(), 'results' => $results]]);
        }

        return $results;
    }

    /**
     * Fetch the feed and sync its rules.
     *
     * @return array{message: string, added: int, updated: int, unchanged: int, removed: int}
     */
    public function pullFeed(): array
    {
        $settings = $this->settings();
        $url = $settings['feed_url'];

        if (! preg_match('~^https?://~i', $url)) {
            throw new RuntimeException('No rule feed URL is set.');
        }

        $response = Http::timeout(30)->acceptJson()->withHeaders(['User-Agent' => 'LaraFire-WAF'])->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('The rule feed answered HTTP '.$response->status().'.');
        }

        $body = $response->body();
        $secret = $this->secret($settings['feed_secret']);

        if ($secret !== '') {
            $sent = (string) $response->header('X-Larafire-Signature');
            $expected = 'sha256='.hash_hmac('sha256', $body, $secret);

            if (! hash_equals($expected, $sent)) {
                throw new RuntimeException('The rule feed signature does not match: the rules were not changed.');
            }
        }

        $data = json_decode($body, true);

        if (! is_array($data) || ($data['format'] ?? null) !== FirewallRuleTransfer::FORMAT || ! is_array($data['rules'] ?? null)) {
            throw new RuntimeException('The rule feed is not a LaraFire rules export.');
        }

        $rows = [];
        $invalid = 0;
        $transfer = app(FirewallRuleTransfer::class);

        foreach ($data['rules'] as $row) {
            $clean = is_array($row) ? $transfer->clean($row) : null;

            if ($clean === null) {
                $invalid++;

                continue;
            }

            // Rules a feed shares keep their own id; without one, the rule itself is the id.
            $clean['source_id'] = (string) ($row['options']['source_id'] ?? $row['id'] ?? sha1($clean['group'].'|'.$clean['name'].'|'.($clean['pattern'] ?? '')));
            $clean['is_enabled'] = (bool) ($row['is_enabled'] ?? true);
            $rows[] = $clean;
        }

        $version = (string) ($data['exported_at'] ?? now()->toIso8601String());
        $result = $this->sync(self::FEED, $version, $rows, static fn (array $row): bool => $row['is_enabled']);
        $result['message'] = sprintf('Rule feed: %d added, %d updated, %d unchanged, %d turned off', $result['added'], $result['updated'], $result['unchanged'], $result['removed'])
            .($invalid > 0 ? sprintf(', %d not valid', $invalid) : '').'.';

        return $result;
    }

    /**
     * Bring a source's rules in line with $rows (each with a "source_id").
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): bool  $enable  whether a new rule starts on
     * @return array{added: int, updated: int, unchanged: int, removed: int}
     */
    public function sync(string $source, string $version, array $rows, callable $enable): array
    {
        if (! FirewallSchema::ready()) {
            throw new RuntimeException('Run php artisan migrate first.');
        }

        $existing = [];
        foreach ($this->rulesFrom($source) as $rule) {
            $existing[(string) ($rule->options['source_id'] ?? '')] = $rule;
        }

        $counts = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0];

        FirewallRule::withoutEvents(function () use ($source, $version, $rows, $enable, &$existing, &$counts): void {
            foreach ($rows as $row) {
                $sourceId = (string) $row['source_id'];
                $options = array_filter(array_merge((array) ($row['options'] ?? []), [
                    'source' => $source,
                    'source_id' => $sourceId,
                    'source_version' => $version,
                    'paranoia' => $row['paranoia'] ?? null,
                    'tags' => $row['tags'] ?? null,
                ]), static fn ($v): bool => $v !== null && $v !== []);

                $values = [
                    'group' => (string) ($row['group'] ?? FirewallRule::GROUP_CUSTOM),
                    'name' => mb_substr((string) $row['name'], 0, 255),
                    'description' => isset($row['description']) ? mb_substr((string) $row['description'], 0, 1000) : null,
                    'action' => (string) $row['action'],
                    'match_type' => (string) ($row['match_type'] ?? 'conditions'),
                    'pattern' => (string) ($row['pattern'] ?? RuleConditions::summary($row['conditions'])),
                    'conditions' => $row['conditions'] ?? null,
                    'severity' => $row['severity'] ?? null,
                    'options' => $options,
                ];

                $rule = $existing[$sourceId] ?? null;
                unset($existing[$sourceId]);

                if ($rule === null) {
                    FirewallRule::query()->create($values + [
                        'is_enabled' => $enable($row),
                        'is_default' => false,
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                        'channels' => $row['channels'] ?? null,
                    ]);
                    $counts['added']++;

                    continue;
                }

                // What the admin set on the rule stays: on / off, schedule, channels, sort order.
                $before = $this->comparable($rule);
                $old = (array) $rule->options;
                foreach (array_diff_key($old, array_flip(array_merge(FirewallRule::SOURCE_KEYS, ['removed_upstream', 'score']))) as $key => $value) {
                    $values['options'][$key] ??= $value; // the admin's own options (e.g. a changed score)
                }
                $rule->fill($values);

                if (! empty($old['removed_upstream'])) {
                    $rule->is_enabled = $enable($row); // back in the source: back on its normal state
                }

                if ($this->comparable($rule) === $before) {
                    if ($rule->isDirty()) {
                        $rule->save(); // only the source version moved on
                    }
                    $counts['unchanged']++;

                    continue;
                }

                $rule->save();
                $counts['updated']++;
            }

            foreach ($existing as $rule) {
                if (! empty($rule->options['removed_upstream'])) {
                    continue;
                }

                $rule->options = array_merge((array) $rule->options, ['removed_upstream' => true]);
                $rule->is_enabled = false;
                $rule->save();
                $counts['removed']++;
            }
        });

        FirewallRule::forgetCache();

        if ($counts['added'] + $counts['updated'] + $counts['removed'] > 0) {
            FirewallAuditLog::record('rule.synced', sprintf('Rules from %s %s: %d added, %d updated, %d turned off', $this->label($source), $version, $counts['added'], $counts['updated'], $counts['removed']), 'rule', null, null, ['source' => $source, 'version' => $version] + $counts);
        }

        return $counts;
    }

    /**
     * Delete every rule from a source.
     */
    public function removeSource(string $source): int
    {
        $ids = $this->rulesFrom($source)->modelKeys();

        foreach (array_chunk($ids, 500) as $chunk) {
            FirewallRule::query()->whereKey($chunk)->delete();
        }

        FirewallRule::forgetCache();

        if ($ids !== []) {
            FirewallAuditLog::record('rule.source_removed', sprintf('Rules from %s removed: %d', $this->label($source), count($ids)), 'rule', null, ['source' => $source, 'count' => count($ids)], null);
        }

        return count($ids);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, FirewallRule>
     */
    public function rulesFrom(string $source): \Illuminate\Database\Eloquent\Collection
    {
        if (! FirewallSchema::ready()) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        // Filtered here, not in SQL: JSON queries differ per database and there are few rules.
        return FirewallRule::query()
            ->whereNotNull('options')
            ->where('options', 'like', '%"source"%')
            ->get()
            ->filter(static fn (FirewallRule $rule): bool => ($rule->options['source'] ?? null) === $source)
            ->values();
    }

    public function secret(string $stored): string
    {
        if (! str_starts_with($stored, 'enc:')) {
            return $stored;
        }

        try {
            return Crypt::decryptString(substr($stored, 4));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function attempt(callable $work): array
    {
        try {
            return ['ok' => true, 'message' => (string) $work()];
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    private function comparable(FirewallRule $rule): string
    {
        $options = (array) $rule->options;
        unset($options['source_version']);
        ksort($options);

        return (string) json_encode([$rule->group, $rule->name, $rule->description, $rule->action, $rule->match_type,
            $rule->pattern, $rule->conditions, $rule->severity, $options, (bool) $rule->is_enabled]);
    }

    private function label(string $source): string
    {
        return match ($source) {
            CrsImporter::SOURCE => 'OWASP CRS',
            self::FEED => 'the rule feed',
            default => $source,
        };
    }
}
