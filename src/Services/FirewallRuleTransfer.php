<?php

namespace Larafire\Services;

use Larafire\Http\Requests\FirewallRuleRequest;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallRule;
use Larafire\Support\FirewallSchema;
use Larafire\Support\FirewallSkips;
use Larafire\Support\LarafireVersion;
use Larafire\Support\RuleConditions;

/**
 * Rules to and from JSON: the Rules page export / import, and the settings backup.
 */
final class FirewallRuleTransfer
{
    public const FORMAT = 'larafire-rules';

    /**
     * @return array{format: string, version: int, larafire: string, exported_at: string, rules: list<array<string, mixed>>}
     */
    public function export(?string $group = null): array
    {
        $fields = ['group', 'name', 'action', 'match_type', 'pattern', 'channels', 'is_enabled', 'is_default', 'sort_order'];

        if (FirewallSchema::ready()) {
            array_push($fields, 'description', 'conditions', 'options', 'severity', 'starts_at', 'expires_at');
        }

        if (\Larafire\Support\Tenancy::appliesTo(new FirewallRule)) {
            $fields[] = 'tenant_id';
        }

        $rules = FirewallRule::query()
            ->when($group !== null && $group !== '', fn ($q) => $q->where('group', $group))
            ->orderBy('group')->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(function (FirewallRule $rule) use ($fields): array {
                $row = [];
                foreach ($fields as $field) {
                    $value = $rule->getAttribute($field);
                    $row[$field] = $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : $value;
                }

                return array_filter($row, static fn ($v): bool => $v !== null);
            })
            ->values()
            ->all();

        return [
            'format' => self::FORMAT,
            'version' => 1,
            'larafire' => LarafireVersion::current(),
            'exported_at' => now()->toIso8601String(),
            'rules' => $rules,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  an export, or a plain list of rules
     * @return array{created: int, skipped: int, invalid: int}
     */
    public function import(array $data, int|string|null $userId = null, bool $enable = true): array
    {
        $rows = array_is_list($data) ? $data : (array) ($data['rules'] ?? []);
        $created = $skipped = $invalid = 0;

        FirewallAuditLog::quietly(function () use ($rows, $userId, $enable, &$created, &$skipped, &$invalid): void {
            foreach ($rows as $row) {
                $clean = is_array($row) ? $this->clean($row) : null;

                if ($clean === null) {
                    $invalid++;

                    continue;
                }

                if ($this->exists($clean)) {
                    $skipped++;

                    continue;
                }

                FirewallRule::query()->create($clean + [
                    'is_enabled' => $enable && (bool) ($row['is_enabled'] ?? true),
                    'is_default' => (bool) ($row['is_default'] ?? false),
                    'created_by' => is_numeric($userId) ? (int) $userId : null,
                ]);
                $created++;
            }
        });

        FirewallRule::forgetCache();

        if ($created > 0) {
            FirewallAuditLog::record('rule.imported', sprintf('Rules imported: %d added, %d skipped, %d not valid', $created, $skipped, $invalid), 'rule', null, null, compact('created', 'skipped', 'invalid'));
        }

        return compact('created', 'skipped', 'invalid');
    }

    /**
     * A valid rule row to create, or null.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    public function clean(array $row): ?array
    {
        $group = strtolower(trim((string) ($row['group'] ?? '')));
        $name = trim((string) ($row['name'] ?? ''));
        $action = strtolower((string) ($row['action'] ?? 'block'));
        $engine = FirewallSchema::ready();

        if (! in_array($group, FirewallRuleRequest::groups(), true) || $name === '') {
            return null;
        }

        $clean = [
            'group' => $group,
            'name' => mb_substr($name, 0, 255),
            'action' => $action,
            'sort_order' => max(0, min(9999, (int) ($row['sort_order'] ?? 0))),
            'channels' => is_array($row['channels'] ?? null) && $row['channels'] !== [] ? array_values(array_map('strval', $row['channels'])) : null,
        ];

        if ($group === FirewallRule::GROUP_CUSTOM) {
            if (! $engine || ! in_array($action, FirewallRule::CUSTOM_ACTIONS, true)) {
                return null;
            }

            $conditions = RuleConditions::normalize($row['conditions'] ?? []);

            if (RuleConditions::errors($conditions) !== []) {
                return null;
            }

            $options = (array) ($row['options'] ?? []);
            $clean += [
                'match_type' => 'conditions',
                'pattern' => RuleConditions::summary($conditions),
                'conditions' => $conditions,
                'options' => array_filter([
                    'limit' => isset($options['limit']) ? max(1, (int) $options['limit']) : null,
                    'window' => isset($options['window']) ? max(1, (int) $options['window']) : null,
                    'ban_minutes' => isset($options['ban_minutes']) ? max(1, (int) $options['ban_minutes']) : null,
                    'skip' => isset($options['skip']) ? FirewallSkips::normalize((array) $options['skip']) : null,
                    'skip_inputs' => isset($options['skip_inputs']) ? array_values(array_map('strval', (array) $options['skip_inputs'])) : null,
                    'score' => isset($options['score']) ? max(1, min(100, (int) $options['score'])) : null,
                ] + array_intersect_key($options, array_flip(FirewallRule::SOURCE_KEYS)), static fn ($v): bool => $v !== null),
            ];
        } else {
            $matchType = strtolower((string) ($row['match_type'] ?? FirewallRule::MATCH_REGEX));
            $pattern = (string) ($row['pattern'] ?? '');

            if (! in_array($action, [FirewallRule::ACTION_BLOCK, FirewallRule::ACTION_ALLOW], true)
                || ! in_array($matchType, [FirewallRule::MATCH_REGEX, FirewallRule::MATCH_CONTAINS, FirewallRule::MATCH_WILDCARD], true)
                || $pattern === '' || mb_strlen($pattern) > 1000
                || ($matchType === FirewallRule::MATCH_REGEX && ! app(FirewallPatternValidator::class)->isValidRegex($pattern))) {
                return null;
            }

            $clean += ['match_type' => $matchType, 'pattern' => $pattern];
        }

        // Multi-tenant: the central admin's import keeps each rule's tenant; a tenant's makes it its own.
        if (\Larafire\Support\Tenancy::appliesTo(new FirewallRule) && \Larafire\Support\Tenancy::current() === null) {
            $clean['tenant_id'] = isset($row['tenant_id']) && $row['tenant_id'] !== '' ? mb_substr((string) $row['tenant_id'], 0, 100) : null;
        }

        if ($engine) {
            $severity = strtolower((string) ($row['severity'] ?? ''));
            $clean['severity'] = in_array($severity, FirewallRule::SEVERITIES, true) ? $severity : null;
            $clean['description'] = isset($row['description']) ? mb_substr((string) $row['description'], 0, 1000) : null;

            foreach (['starts_at', 'expires_at'] as $field) {
                try {
                    $clean[$field] = ! empty($row[$field]) ? \Illuminate\Support\Carbon::parse((string) $row[$field]) : null;
                } catch (\Throwable) {
                    $clean[$field] = null;
                }
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $clean
     */
    private function exists(array $clean): bool
    {
        $query = FirewallRule::query()
            ->where('group', $clean['group'])
            ->where('action', $clean['action'])
            ->where('match_type', $clean['match_type'])
            ->where('pattern', $clean['pattern']);

        return $query->exists();
    }
}
