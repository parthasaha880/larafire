<?php

namespace Larafire\Services;

use Illuminate\Support\Str;
use Larafire\Models\FirewallRule;
use Larafire\Models\FirewallSetting;

final class FirewallConfig
{
    public function enabled(): bool
    {
        $override = FirewallSetting::getValue('enabled');

        if (is_array($override) && array_key_exists('value', $override)) {
            return (bool) $override['value'];
        }

        return (bool) config('firewall.enabled', true);
    }

    /**
     * @return array<string, mixed>
     */
    public function middleware(string $name): array
    {
        $base = (array) config("firewall.middleware.{$name}", []);
        $override = FirewallSetting::getValue("middleware.{$name}");

        if (is_array($override)) {
            $base = array_replace_recursive($base, $override);
        }

        return $this->applyDatabaseRules($name, $base);
    }

    public function middlewareEnabled(string $name): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        $config = $this->middleware($name);

        return (bool) ($config['enabled'] ?? true);
    }

    /**
     * @return list<string>
     */
    public function allMiddlewareAliases(): array
    {
        return array_values((array) config('firewall.all_middleware', []));
    }

    /**
     * @return list<string>
     */
    public function exceptRoutes(): array
    {
        return array_values((array) config('firewall.except', []));
    }

    /**
     * @return list<string>
     */
    public function configWhitelist(): array
    {
        return array_values((array) config('firewall.whitelist', []));
    }

    /**
     * @return array{abort: bool, code: int, redirect: ?string, view: ?string}
     */
    public function blockOptions(): array
    {
        return [
            'abort' => (bool) config('firewall.block.abort', true),
            'code' => (int) config('firewall.block.code', 403),
            'redirect' => config('firewall.block.redirect'),
            'view' => config('firewall.block.view'),
        ];
    }

    /**
     * @return array{web: bool, mobile: bool, api: bool}
     */
    public function channels(): array
    {
        $base = [
            'web' => (bool) config('firewall.channels.web', true),
            'mobile' => (bool) config('firewall.channels.mobile', true),
            'api' => (bool) config('firewall.channels.api', true),
        ];

        $override = FirewallSetting::getValue('channels');

        if (is_array($override)) {
            return [
                'web' => (bool) ($override['web'] ?? $base['web']),
                'mobile' => (bool) ($override['mobile'] ?? $base['mobile']),
                'api' => (bool) ($override['api'] ?? $base['api']),
            ];
        }

        return $base;
    }

    public function channelEnabled(string $channel): bool
    {
        $channels = $this->channels();
        $key = strtolower($channel);

        if (! array_key_exists($key, $channels)) {
            return true;
        }

        return (bool) $channels[$key];
    }

    /**
     * @return list<string>
     */
    public function skipMiddlewareForChannel(string $middleware): array
    {
        $map = (array) config('firewall.skip_middleware_for_channels', []);

        return array_values(array_map('strval', (array) ($map[$middleware] ?? [])));
    }

    public function shouldSkipMiddlewareForChannel(string $middleware, string $channel): bool
    {
        return in_array(strtolower($channel), $this->skipMiddlewareForChannel($middleware), true);
    }

    /**
     * @return array{enabled: bool, to: list<string>}
     */
    public function mailNotifications(): array
    {
        $base = [
            'enabled' => (bool) config('firewall.notifications.mail.enabled', false),
            'to' => array_values((array) config('firewall.notifications.mail.to', [])),
        ];

        $override = FirewallSetting::getValue('notifications.mail');

        if (is_array($override)) {
            return array_replace_recursive($base, $override);
        }

        return $base;
    }

    public function ruleLabel(?string $name): string
    {
        if ($name === null || $name === '') {
            return 'Unknown';
        }

        $labels = (array) config('firewall.rule_labels', []);

        return (string) ($labels[$name] ?? strtoupper($name));
    }

    /**
     * @return array<string, string>
     */
    public function ruleLabels(): array
    {
        return (array) config('firewall.rule_labels', []);
    }

    /**
     * @return list<array{action: string, match_type: string, pattern: string, name: string}>
     */
    public function databaseRulesFor(string $group): array
    {
        return FirewallRule::cachedEnabledByGroup()[$group] ?? [];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function applyDatabaseRules(string $name, array $config): array
    {
        $rules = $this->databaseRulesFor($name);

        if ($rules === []) {
            return $config;
        }

        $block = array_values(array_filter($rules, fn (array $rule): bool => ($rule['action'] ?? '') === FirewallRule::ACTION_BLOCK));
        $allow = array_values(array_filter($rules, fn (array $rule): bool => ($rule['action'] ?? '') === FirewallRule::ACTION_ALLOW));

        if (in_array($name, ['xss', 'sqli', 'lfi', 'php', 'session', 'rfi'], true)) {
            $config['patterns'] = $this->rulesToRegexList($block);
        }

        if ($name === 'swear') {
            $config['words'] = array_map(
                fn (array $rule): string => (string) $rule['pattern'],
                $block
            );
        }

        if ($name === 'bot') {
            $config['crawlers'] = [
                'block' => array_map(fn (array $rule): string => (string) $rule['pattern'], $block),
                'allow' => array_map(fn (array $rule): string => (string) $rule['pattern'], $allow),
            ];
        }

        if ($name === 'agent') {
            $config['browsers'] = [
                'block' => array_map(fn (array $rule): string => (string) $rule['pattern'], $block),
                'allow' => array_map(fn (array $rule): string => (string) $rule['pattern'], $allow),
            ];
            $config['platforms'] = ['allow' => [], 'block' => []];
            $config['devices'] = ['allow' => [], 'block' => []];
        }

        if ($name === 'referrer') {
            $config['block'] = array_map(fn (array $rule): string => (string) $rule['pattern'], $block);
            $config['allow'] = array_map(fn (array $rule): string => (string) $rule['pattern'], $allow);
        }

        if ($name === 'url') {
            $config['suspicious'] = array_map(fn (array $rule): string => (string) $rule['pattern'], $block);
        }

        return $config;
    }

    /**
     * @param  list<array{action: string, match_type: string, pattern: string, name: string}>  $rules
     * @return list<string>
     */
    private function rulesToRegexList(array $rules): array
    {
        $patterns = [];

        foreach ($rules as $rule) {
            $compiled = $this->compileRuleToRegex($rule);

            if ($compiled !== null) {
                $patterns[] = $compiled;
            }
        }

        return $patterns;
    }

    /**
     * @param  array{action: string, match_type: string, pattern: string, name: string}  $rule
     */
    private function compileRuleToRegex(array $rule): ?string
    {
        $pattern = (string) ($rule['pattern'] ?? '');

        if ($pattern === '') {
            return null;
        }

        $compiled = match ($rule['match_type'] ?? FirewallRule::MATCH_REGEX) {
            FirewallRule::MATCH_REGEX => $pattern,
            FirewallRule::MATCH_CONTAINS => '#'.preg_quote($pattern, '#').'#i',
            FirewallRule::MATCH_WILDCARD => '#^'.str_replace(['\*', '\?'], ['.*', '.'], preg_quote($pattern, '#')).'$#i',
            default => null,
        };

        if ($compiled === null) {
            return null;
        }

        if (! app(FirewallPatternValidator::class)->isValidRegex($compiled)) {
            return null;
        }

        return $compiled;
    }

    public function pathMatchesWildcard(string $path, string $pattern): bool
    {
        $path = strtolower($path);
        $pattern = strtolower($pattern);
        $base = strtolower(basename($path));

        return Str::is($pattern, $path) || Str::is($pattern, $base);
    }
}
