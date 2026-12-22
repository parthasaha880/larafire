<?php

namespace Larafire\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Larafire\Models\FirewallRule;

final class FirewallPatternValidator
{
    /**
     * Validate configured + database regex patterns at boot and repair known broken rules.
     *
     * @return array{invalid_config: list<string>, repaired: int, disabled: int, synced: int, pruned: int}
     */
    public function validateAndRepair(): array
    {
        $invalidConfig = $this->validateConfigPatterns();

        if (! $this->firewallRulesTableReady()) {
            return [
                'invalid_config' => $invalidConfig,
                'repaired' => 0,
                'disabled' => 0,
                'synced' => 0,
                'pruned' => 0,
            ];
        }

        /** @var array{repaired: int, disabled: int, synced: int, pruned: int} $dbState */
        $dbState = Cache::remember('firewall.pattern_repair_state', now()->addHours(6), function (): array {
            return [
                'repaired' => $this->repairKnownBrokenDatabaseRules(),
                'disabled' => $this->disableInvalidDatabaseRegexRules(),
                'synced' => $this->syncConfigPatterns(['sqli', 'lfi', 'php']),
                'pruned' => $this->pruneDuplicateDefaultRules(['sqli', 'lfi', 'php']),
            ];
        });

        return [
            'invalid_config' => $invalidConfig,
            'repaired' => (int) ($dbState['repaired'] ?? 0),
            'disabled' => (int) ($dbState['disabled'] ?? 0),
            'synced' => (int) ($dbState['synced'] ?? 0),
            'pruned' => (int) ($dbState['pruned'] ?? 0),
        ];
    }

    public function isValidRegex(string $pattern): bool
    {
        if ($pattern === '') {
            return false;
        }

        static $known = [];

        if (isset($known[$pattern])) {
            return $known[$pattern];
        }

        set_error_handler(static fn () => true);
        $result = preg_match($pattern, '');
        restore_error_handler();

        if (count($known) > 2000) {
            $known = [];
        }

        return $known[$pattern] = $result !== false;
    }

    /**
     * @return list<string>
     */
    private function validateConfigPatterns(): array
    {
        $invalid = [];
        $middleware = (array) config('firewall.middleware', []);

        foreach ($middleware as $name => $settings) {
            foreach ((array) ($settings['patterns'] ?? []) as $pattern) {
                $pattern = (string) $pattern;

                if ($pattern === '' || $this->isValidRegex($pattern)) {
                    continue;
                }

                $invalid[] = "{$name}: {$pattern}";
                Log::error("Firewall config pattern is invalid and will never match [{$name}]: {$pattern}");
            }
        }

        return $invalid;
    }

    private function repairKnownBrokenDatabaseRules(): int
    {
        $broken = '#(--|#|/\*|\*/|;)\s*$#m';
        $fixed = '~(--|\#|/\*|\*/|;)\s*$~m';

        $updated = FirewallRule::query()
            ->where('group', 'sqli')
            ->where('match_type', FirewallRule::MATCH_REGEX)
            ->where('pattern', $broken)
            ->update([
                'pattern' => $fixed,
                'name' => 'SQLI pattern (trailing comment / terminator)',
            ]);

        if ($updated > 0) {
            FirewallRule::forgetCache();
            Log::warning("Firewall repaired {$updated} broken SQLi trailing-comment pattern(s) in the database.");
        }

        return $updated;
    }

    private function disableInvalidDatabaseRegexRules(): int
    {
        $disabled = 0;

        $rules = FirewallRule::query()
            ->where('match_type', FirewallRule::MATCH_REGEX)
            ->where('is_enabled', true)
            ->get(['id', 'group', 'name', 'pattern']);

        foreach ($rules as $rule) {
            $pattern = (string) $rule->pattern;

            if ($this->isValidRegex($pattern)) {
                continue;
            }

            $rule->update(['is_enabled' => false]);
            $disabled++;
            Log::error("Firewall disabled invalid database regex rule #{$rule->id} [{$rule->group}] {$rule->name}: {$pattern}");
        }

        if ($disabled > 0) {
            FirewallRule::forgetCache();
        }

        return $disabled;
    }

    /**
     * Insert missing config patterns and disable superseded default/synced rules.
     *
     * @param  list<string>  $groups
     */
    private function syncConfigPatterns(array $groups): int
    {
        $changed = 0;
        $middleware = (array) config('firewall.middleware', []);

        foreach ($groups as $group) {
            $hasRules = FirewallRule::query()->where('group', $group)->exists();

            if (! $hasRules) {
                continue;
            }

            $configPatterns = [];

            foreach ((array) ($middleware[$group]['patterns'] ?? []) as $pattern) {
                $pattern = (string) $pattern;

                if ($pattern !== '' && $this->isValidRegex($pattern)) {
                    $configPatterns[] = $pattern;
                }
            }

            if ($configPatterns === []) {
                continue;
            }

            // Retire default/synced rules that no longer match current config.
            $stale = FirewallRule::query()
                ->where('group', $group)
                ->where('match_type', FirewallRule::MATCH_REGEX)
                ->where('is_default', true)
                ->where('is_enabled', true)
                ->whereNotIn('pattern', $configPatterns)
                ->get();

            foreach ($stale as $rule) {
                $rule->update(['is_enabled' => false]);
                $changed++;
                Log::info("Firewall disabled superseded default rule #{$rule->id} [{$group}].");
            }

            foreach ($configPatterns as $index => $pattern) {
                $exists = FirewallRule::query()
                    ->where('group', $group)
                    ->where('match_type', FirewallRule::MATCH_REGEX)
                    ->where('pattern', $pattern)
                    ->exists();

                if ($exists) {
                    // Re-enable if a matching default was previously disabled.
                    FirewallRule::query()
                        ->where('group', $group)
                        ->where('match_type', FirewallRule::MATCH_REGEX)
                        ->where('pattern', $pattern)
                        ->where('is_default', true)
                        ->where('is_enabled', false)
                        ->update(['is_enabled' => true]);

                    continue;
                }

                FirewallRule::query()->create([
                    'group' => $group,
                    'name' => strtoupper($group).' pattern #'.($index + 1).' (synced)',
                    'action' => FirewallRule::ACTION_BLOCK,
                    'match_type' => FirewallRule::MATCH_REGEX,
                    'pattern' => $pattern,
                    'is_default' => true,
                    'is_enabled' => true,
                    'sort_order' => 100 + $index,
                ]);
                $changed++;
            }
        }

        if ($changed > 0) {
            FirewallRule::forgetCache();
            Log::info("Firewall synced/retired {$changed} detection pattern rule(s) from config.");
        }

        return $changed;
    }

    /**
     * Keep one enabled copy of each identical default regex pattern.
     *
     * @param  list<string>  $groups
     */
    private function pruneDuplicateDefaultRules(array $groups): int
    {
        $pruned = 0;

        foreach ($groups as $group) {
            $duplicates = FirewallRule::query()
                ->where('group', $group)
                ->where('match_type', FirewallRule::MATCH_REGEX)
                ->where('is_default', true)
                ->where('is_enabled', true)
                ->orderBy('id')
                ->get(['id', 'pattern']);

            $seen = [];

            foreach ($duplicates as $rule) {
                $pattern = (string) $rule->pattern;

                if (isset($seen[$pattern])) {
                    $rule->update(['is_enabled' => false]);
                    $pruned++;

                    continue;
                }

                $seen[$pattern] = $rule->id;
            }
        }

        if ($pruned > 0) {
            FirewallRule::forgetCache();
            Log::info("Firewall pruned {$pruned} duplicate default detection rule(s).");
        }

        return $pruned;
    }

    private function firewallRulesTableReady(): bool
    {
        try {
            return Schema::hasTable('firewall_rules');
        } catch (\Throwable) {
            return false;
        }
    }
}
