<?php

namespace Larafire\Services\Crs;

use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallRule;
use Larafire\Models\FirewallSetting;
use Larafire\Services\RuleUpdater;
use RuntimeException;

/**
 * OWASP Core Rule Set as LaraFire custom rules.
 *
 * Every importable CRS rule becomes a custom rule (source "crs", sort order after your own rules),
 * all paranoia levels at once; those above the chosen paranoia level start off. The import mode
 * decides what a match does:
 * - score (default): adds the rule's CRS points (critical 5, error 4, warning 3, notice 2) to the
 *   request's anomaly score; the request is blocked when it reaches the threshold (5, as in CRS).
 * - log: only records matches, to try the rules before they block anything.
 * - block: every match blocks on its own (strict; more false positives).
 */
final class CrsImporter
{
    public const SOURCE = 'crs';

    public const SETTING = 'crs';

    public const MODES = ['score', 'log', 'block'];

    /** Imported rules run after the admin's own (sort order 0–8999). */
    private const SORT_BASE = 9000;

    public function __construct(
        private readonly CrsParser $parser,
        private readonly CrsSource $source,
        private readonly RuleUpdater $updater,
    ) {}

    /**
     * @return array{paranoia: int, mode: string, version: string, imported_at: ?string, skipped: array<string, int>}
     */
    public function settings(): array
    {
        $saved = (array) FirewallSetting::getValue(self::SETTING, []);

        return [
            'paranoia' => max(1, min(4, (int) ($saved['paranoia'] ?? config('firewall.crs.paranoia', 1)))),
            'mode' => in_array($saved['mode'] ?? null, self::MODES, true) ? $saved['mode'] : (in_array(config('firewall.crs.mode'), self::MODES, true) ? config('firewall.crs.mode') : 'score'),
            'version' => (string) ($saved['version'] ?? ''),
            'imported_at' => isset($saved['imported_at']) ? (string) $saved['imported_at'] : null,
            'skipped' => (array) ($saved['skipped'] ?? []),
        ];
    }

    /**
     * How many CRS rules there are, how many are on, per paranoia level.
     *
     * @return array{total: int, enabled: int, removed: int, levels: array<int, array{total: int, enabled: int}>}
     */
    public function status(): array
    {
        $levels = [];
        $total = $enabled = $removed = 0;

        foreach ($this->updater->rulesFrom(self::SOURCE) as $rule) {
            $level = max(1, min(4, (int) ($rule->options['paranoia'] ?? 1)));
            $levels[$level] ??= ['total' => 0, 'enabled' => 0];
            $levels[$level]['total']++;
            $total++;

            if (! empty($rule->options['removed_upstream'])) {
                $removed++;
            } elseif ($rule->is_enabled) {
                $levels[$level]['enabled']++;
                $enabled++;
            }
        }

        ksort($levels);

        return compact('total', 'enabled', 'removed', 'levels');
    }

    /**
     * Import rule files (from an upload or a release).
     *
     * @param  array<string, string>  $files  path → contents
     * @return array{version: string, added: int, updated: int, unchanged: int, removed: int, imported: int, skipped: int, message: string}
     */
    public function import(array $files, ?string $version = null): array
    {
        $parsed = $this->parser->parse($files);

        if ($parsed['files'] === 0) {
            throw new RuntimeException('No Core Rule Set rule files (REQUEST-9xx-*.conf) were found.');
        }

        if ($parsed['rules'] === []) {
            throw new RuntimeException('None of the rules in these files can be used here.');
        }

        $settings = $this->settings();
        $version = $version ?: (CrsSource::versionOf($files) ?: 'custom');
        $rows = [];

        foreach (array_values($parsed['rules']) as $i => $rule) {
            $rows[] = $this->row($rule, $settings['mode'], $version, min(9999, self::SORT_BASE + $i));
        }

        $paranoia = $settings['paranoia'];
        $result = $this->updater->sync(self::SOURCE, $version, $rows, static fn (array $row): bool => (int) $row['paranoia'] <= $paranoia);
        $skipped = array_sum($parsed['skipped']);

        FirewallSetting::putValue(self::SETTING, array_merge((array) FirewallSetting::getValue(self::SETTING, []), [
            'version' => $version,
            'imported_at' => now()->toIso8601String(),
            'skipped' => $parsed['skipped'],
            'paranoia' => $paranoia,
            'mode' => $settings['mode'],
        ]));

        return $result + [
            'version' => $version,
            'imported' => count($rows),
            'skipped' => $skipped,
            'message' => sprintf('OWASP CRS %s: %d added, %d updated, %d unchanged, %d turned off; %d rules could not be used here.', $version, $result['added'], $result['updated'], $result['unchanged'], $result['removed'], $skipped),
        ];
    }

    /**
     * Download and import the newest release when it is newer than the one installed.
     *
     * @return array{message: string, version: string, changed: bool}
     */
    public function update(bool $force = false): array
    {
        $installed = $this->settings()['version'];
        $latest = $this->source->latest($force || $installed === '' ? null : $installed);

        if ($latest['files'] === []) {
            return ['message' => 'OWASP CRS '.$installed.' is the newest release.', 'version' => $installed, 'changed' => false];
        }

        $result = $this->import($latest['files'], $latest['version']);

        return ['message' => $result['message'], 'version' => $result['version'], 'changed' => true];
    }

    /**
     * Change the paranoia level: rules newly inside it are turned on, those above it off. Rules at
     * levels that stay inside keep their on / off state (a rule turned off for a false positive stays off).
     */
    public function setParanoia(int $level): int
    {
        $level = max(1, min(4, $level));
        $old = $this->settings()['paranoia'];
        $changed = 0;

        if ($level !== $old) {
            FirewallRule::withoutEvents(function () use ($level, $old, &$changed): void {
                foreach ($this->updater->rulesFrom(self::SOURCE) as $rule) {
                    $p = (int) ($rule->options['paranoia'] ?? 1);

                    if (! empty($rule->options['removed_upstream'])) {
                        continue;
                    }

                    $on = $p <= $level;
                    $crossed = $level > $old ? ($p > $old && $p <= $level) : ($p > $level && $p <= $old);

                    if ($crossed && $rule->is_enabled !== $on) {
                        $rule->forceFill(['is_enabled' => $on])->save();
                        $changed++;
                    }
                }
            });
            FirewallRule::forgetCache();
            FirewallAuditLog::record('crs.paranoia', sprintf('OWASP CRS paranoia level %d → %d (%d rules switched)', $old, $level, $changed), 'setting', self::SETTING, ['paranoia' => $old], ['paranoia' => $level]);
        }

        FirewallSetting::putValue(self::SETTING, array_merge((array) FirewallSetting::getValue(self::SETTING, []), ['paranoia' => $level]));

        return $changed;
    }

    /**
     * Change what a match does, for every CRS rule.
     */
    public function setMode(string $mode): int
    {
        if (! in_array($mode, self::MODES, true)) {
            throw new RuntimeException('Unknown mode.');
        }

        $old = $this->settings()['mode'];
        $action = self::action($mode);
        $changed = 0;

        if ($mode !== $old) {
            FirewallRule::withoutEvents(function () use ($action, &$changed): void {
                foreach ($this->updater->rulesFrom(self::SOURCE) as $rule) {
                    if ($rule->action !== $action) {
                        $rule->forceFill(['action' => $action])->save();
                        $changed++;
                    }
                }
            });
            FirewallRule::forgetCache();
            FirewallAuditLog::record('crs.mode', sprintf('OWASP CRS mode %s → %s', $old, $mode), 'setting', self::SETTING, ['mode' => $old], ['mode' => $mode]);
        }

        FirewallSetting::putValue(self::SETTING, array_merge((array) FirewallSetting::getValue(self::SETTING, []), ['mode' => $mode]));

        return $changed;
    }

    public function remove(): int
    {
        $count = $this->updater->removeSource(self::SOURCE);
        $saved = (array) FirewallSetting::getValue(self::SETTING, []);
        unset($saved['version'], $saved['imported_at'], $saved['skipped']);
        FirewallSetting::putValue(self::SETTING, $saved);

        return $count;
    }

    public static function action(string $mode): string
    {
        return match ($mode) {
            'log' => FirewallRule::ACTION_LOG,
            'block' => FirewallRule::ACTION_BLOCK,
            default => FirewallRule::ACTION_SCORE,
        };
    }

    /**
     * @param  array<string, mixed>  $rule  a parsed CRS rule
     * @return array<string, mixed>
     */
    private function row(array $rule, string $mode, string $version, int $sort): array
    {
        $tags = array_values(array_filter((array) $rule['tags'], static fn (string $t): bool => ! str_starts_with($t, 'paranoia-level/') && $t !== 'OWASP_CRS' && ! str_starts_with($t, 'capec/')));

        return [
            'source_id' => $rule['source_id'],
            'group' => FirewallRule::GROUP_CUSTOM,
            'name' => $rule['name'],
            'description' => mb_substr(sprintf('OWASP CRS %s rule %s · paranoia level %d%s', $version, $rule['source_id'], $rule['paranoia'], $tags !== [] ? ' · '.implode(', ', $tags) : ''), 0, 1000),
            'action' => self::action($mode),
            'severity' => $rule['severity'],
            'conditions' => $rule['conditions'],
            'options' => ['score' => (int) $rule['score']],
            'paranoia' => (int) $rule['paranoia'],
            'tags' => $tags,
            'sort_order' => $sort,
        ];
    }
}
