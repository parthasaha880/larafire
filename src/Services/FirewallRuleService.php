<?php

namespace Larafire\Services;

use Larafire\Models\FirewallRule;

final class FirewallRuleService
{
    public function __construct(private readonly FirewallConfig $config) {}

    /**
     * Insert built-in defaults from config. Skips patterns that already exist.
     *
     * @return array{created: int, skipped: int}
     */
    public function generateDefaults(?int $userId = null): array
    {
        $created = 0;
        $skipped = 0;
        $sort = 0;

        foreach ($this->defaultRuleDefinitions() as $definition) {
            $sort++;

            $exists = FirewallRule::query()
                ->where('group', $definition['group'])
                ->where('action', $definition['action'])
                ->where('match_type', $definition['match_type'])
                ->where('pattern', $definition['pattern'])
                ->exists();

            if ($exists) {
                $skipped++;

                continue;
            }

            FirewallRule::query()->create([
                ...$definition,
                'is_default' => true,
                'is_enabled' => true,
                'sort_order' => $definition['sort_order'] ?? $sort,
                'created_by' => $userId,
            ]);

            $created++;
        }

        FirewallRule::forgetCache();

        return compact('created', 'skipped');
    }

    /**
     * @return list<array{group: string, name: string, action: string, match_type: string, pattern: string, sort_order?: int}>
     */
    public function defaultRuleDefinitions(): array
    {
        $definitions = [];
        $middleware = (array) config('firewall.middleware', []);
        $labels = $this->config->ruleLabels();

        foreach (['xss', 'sqli', 'lfi', 'php', 'session', 'rfi'] as $group) {
            foreach ((array) ($middleware[$group]['patterns'] ?? []) as $index => $pattern) {
                $definitions[] = [
                    'group' => $group,
                    'name' => ($labels[$group] ?? strtoupper($group)).' pattern #'.($index + 1),
                    'action' => FirewallRule::ACTION_BLOCK,
                    'match_type' => FirewallRule::MATCH_REGEX,
                    'pattern' => (string) $pattern,
                    'sort_order' => $index + 1,
                ];
            }
        }

        foreach ((array) ($middleware['swear']['words'] ?? []) as $index => $word) {
            if ($word === '') {
                continue;
            }

            $definitions[] = [
                'group' => 'swear',
                'name' => 'Blocked word: '.$word,
                'action' => FirewallRule::ACTION_BLOCK,
                'match_type' => FirewallRule::MATCH_CONTAINS,
                'pattern' => (string) $word,
                'sort_order' => $index + 1,
            ];
        }

        foreach ((array) ($middleware['bot']['crawlers']['block'] ?? []) as $index => $bot) {
            $definitions[] = [
                'group' => 'bot',
                'name' => 'Block bot: '.$bot,
                'action' => FirewallRule::ACTION_BLOCK,
                'match_type' => FirewallRule::MATCH_CONTAINS,
                'pattern' => (string) $bot,
                'sort_order' => $index + 1,
            ];
        }

        foreach ((array) ($middleware['bot']['crawlers']['allow'] ?? []) as $index => $bot) {
            $definitions[] = [
                'group' => 'bot',
                'name' => 'Allow bot: '.$bot,
                'action' => FirewallRule::ACTION_ALLOW,
                'match_type' => FirewallRule::MATCH_CONTAINS,
                'pattern' => (string) $bot,
                'sort_order' => 100 + $index,
            ];
        }

        foreach (['browsers', 'platforms', 'devices'] as $bucket) {
            foreach ((array) ($middleware['agent'][$bucket]['block'] ?? []) as $index => $value) {
                $definitions[] = [
                    'group' => 'agent',
                    'name' => 'Block '.$bucket.': '.$value,
                    'action' => FirewallRule::ACTION_BLOCK,
                    'match_type' => FirewallRule::MATCH_CONTAINS,
                    'pattern' => (string) $value,
                    'sort_order' => $index + 1,
                ];
            }
        }

        foreach ((array) ($middleware['referrer']['block'] ?? []) as $index => $value) {
            $definitions[] = [
                'group' => 'referrer',
                'name' => 'Block referrer: '.$value,
                'action' => FirewallRule::ACTION_BLOCK,
                'match_type' => FirewallRule::MATCH_CONTAINS,
                'pattern' => (string) $value,
                'sort_order' => $index + 1,
            ];
        }

        foreach ((array) ($middleware['referrer']['allow'] ?? []) as $index => $value) {
            $definitions[] = [
                'group' => 'referrer',
                'name' => 'Allow referrer: '.$value,
                'action' => FirewallRule::ACTION_ALLOW,
                'match_type' => FirewallRule::MATCH_CONTAINS,
                'pattern' => (string) $value,
                'sort_order' => 100 + $index,
            ];
        }

        $defaultUrlPaths = [
            ['.env', 'Block .env probe'],
            ['wp-admin*', 'Block WordPress admin scanner'],
            ['wp-login*', 'Block WordPress login scanner'],
            ['phpmyadmin*', 'Block phpMyAdmin scanner'],
            ['vendor/phpunit*', 'Block PHPUnit remote exploit path'],
            ['*.php.bak', 'Block backup PHP files'],
            ['xmlrpc.php', 'Block XML-RPC endpoint'],
        ];

        foreach ($defaultUrlPaths as $index => [$pattern, $name]) {
            $definitions[] = [
                'group' => 'url',
                'name' => $name,
                'action' => FirewallRule::ACTION_BLOCK,
                'match_type' => FirewallRule::MATCH_WILDCARD,
                'pattern' => $pattern,
                'sort_order' => $index + 1,
            ];
        }

        return $definitions;
    }
}
