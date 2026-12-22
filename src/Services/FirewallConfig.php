<?php

namespace Larafire\Services;

use Illuminate\Support\Str;
use Larafire\Models\FirewallRule;
use Larafire\Models\FirewallSetting;
use Larafire\Support\ProtectionProfiles;
use Larafire\Support\RuleDefaults;

final class FirewallConfig
{
    private ?bool $publishedConfigPredatesProfiles = null;

    public function enabled(): bool
    {
        $override = FirewallSetting::getValue('enabled');

        if (is_array($override) && array_key_exists('value', $override)) {
            return (bool) $override['value'];
        }

        return (bool) config('firewall.enabled', true);
    }

    /**
     * Emergency lockdown: the strictest protection for everyone, every check blocking (Monitor
     * only is ignored), and optionally a browser check for every visitor. Ends by itself at "until".
     *
     * @return array{active: bool, since: ?int, until: ?int, by: ?string, reason: ?string, challenge: bool}
     */
    public function lockdown(): array
    {
        $stored = FirewallSetting::getValue('lockdown');
        $stored = is_array($stored) ? $stored : [];
        $until = isset($stored['until']) && is_numeric($stored['until']) ? (int) $stored['until'] : null;
        $active = ! empty($stored['active']) && ($until === null || $until > time());

        return [
            'active' => $active,
            'since' => isset($stored['since']) && is_numeric($stored['since']) ? (int) $stored['since'] : null,
            'until' => $until,
            'by' => isset($stored['by']) ? (string) $stored['by'] : null,
            'reason' => isset($stored['reason']) ? (string) $stored['reason'] : null,
            'challenge' => ! empty($stored['challenge']),
        ];
    }

    public function lockdownActive(): bool
    {
        return $this->enabled() && $this->lockdown()['active'];
    }

    /**
     * What happens when a check itself fails (an error in LaraFire, not an attack):
     * open = log it and let the request through (default), closed = refuse the request (503).
     */
    public function failMode(): string
    {
        $stored = FirewallSetting::getValue('fail_mode');
        $mode = strtolower((string) (is_array($stored) ? ($stored['value'] ?? '') : ''));

        if (! in_array($mode, ['open', 'closed'], true)) {
            $mode = strtolower((string) config('firewall.fail_mode', 'open'));
        }

        return $mode === 'closed' ? 'closed' : 'open';
    }

    /** Days attack logs are kept (0 = forever): Settings, else firewall.log.retention_days. */
    /**
     * Anomaly score at which "Add to anomaly score" rules block a request (OWASP CRS default: 5).
     */
    public function anomalyThreshold(): int
    {
        $stored = FirewallSetting::getValue('anomaly');

        if (is_array($stored) && isset($stored['threshold'])) {
            return max(1, min(1000, (int) $stored['threshold']));
        }

        return max(1, min(1000, (int) config('firewall.anomaly_threshold', 5)));
    }

    public function logRetentionDays(): int
    {
        $stored = FirewallSetting::getValue('log.retention');

        if (is_array($stored) && array_key_exists('days', $stored)) {
            return max(0, (int) $stored['days']);
        }

        return max(0, (int) config('firewall.log.retention_days', 0));
    }

    /** Count requests and visitors for the dashboard's traffic panel (Settings, else FIREWALL_TRAFFIC_STATS). */
    public function trafficTracking(): bool
    {
        $override = FirewallSetting::getValue('traffic.track');

        if (is_array($override) && array_key_exists('value', $override)) {
            return (bool) $override['value'];
        }

        return (bool) config('firewall.traffic.track', true);
    }

    /**
     * @return array<string, mixed>
     */
    public function middleware(string $name, ?string $channel = null): array
    {
        $version = FirewallSetting::version();
        if ($this->memoVersion !== $version) {
            $this->memo = [];
            $this->memoVersion = $version;
        }

        // Per tenant too: custom rules include the tenant's own.
        return $this->memo[$name.'|'.$channel.\Larafire\Support\Tenancy::cacheSuffix()] ??= $this->resolveMiddleware($name, $channel);
    }

    /** @var array<string, array<string, mixed>> resolved rules, rebuilt when the settings reload */
    private array $memo = [];

    private int $memoVersion = -1;

    /**
     * @return array<string, mixed>
     */
    private function resolveMiddleware(string $name, ?string $channel): array
    {
        // Defaults for detectors newer than the app's published config, under the file's values.
        $base = self::mergeRule(RuleDefaults::for($name), (array) config("firewall.middleware.{$name}", []));
        $override = FirewallSetting::getValue("middleware.{$name}");

        if (is_array($override)) {
            $base = self::mergeRule($base, $override);
        }

        // A preset profile owns rule on/off + auto-block thresholds; "custom" keeps the overrides.
        // An emergency lockdown runs the strictest preset until it ends.
        $lockdown = $this->lockdown();
        $base = ProtectionProfiles::apply($lockdown['active'] ? ProtectionProfiles::ADVANCED : $this->profile(), $name, $base);

        if ($lockdown['active'] && $name === 'challenge' && $lockdown['challenge']) {
            $base['enabled'] = true;
            $base['everyone'] = true;
        }

        return $this->applyDatabaseRules($name, $base, $channel);
    }

    /**
     * Active protection profile: basic | standard | advanced | custom.
     */
    public function profile(): string
    {
        // 1. Chosen in Settings.
        $stored = FirewallSetting::getValue('profile');
        $profile = strtolower((string) (is_array($stored) ? ($stored['value'] ?? '') : ''));

        if (ProtectionProfiles::isValid($profile)) {
            return $profile;
        }

        // 2. Set explicitly via FIREWALL_PROFILE / config.
        $configured = strtolower(trim((string) config('firewall.profile', '')));

        if (ProtectionProfiles::isValid($configured)) {
            return $configured;
        }

        // 3. Upgrades never lose their tuning: an install that already has settings keeps
        //    behaving exactly as before (Custom) until an admin picks a preset.
        return $this->hasPreProfileSettings() ? ProtectionProfiles::CUSTOM : ProtectionProfiles::DEFAULT;
    }

    /**
     * True when this install was configured before protection profiles existed:
     * settings were saved in the admin UI, or config/firewall.php was published from
     * an older version (it has no "profile" key, so its per-rule flags are the user's).
     */
    public function hasPreProfileSettings(): bool
    {
        try {
            if (FirewallSetting::cached() !== []) {
                return true;
            }
        } catch (\Throwable) {
            // Table missing (migrations not run yet) — fall through to the file check.
        }

        return $this->publishedConfigPredatesProfiles ??= (static function (): bool {
            $path = function_exists('config_path') ? config_path('firewall.php') : null;

            if ($path === null || ! is_file($path)) {
                return false;
            }

            return ! str_contains((string) file_get_contents($path), "'profile'");
        })();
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
        $configured = array_values((array) config('firewall.all_middleware', []));
        $aliases = [];

        // Canonical order; rules newer than the published list join it, removed ones stay out.
        foreach (RuleDefaults::ORDER as $rule) {
            $alias = 'firewall.'.$rule;

            if (in_array($alias, $configured, true) || in_array($rule, RuleDefaults::ADDED, true)) {
                $aliases[] = $alias;
            }
        }

        foreach ($configured as $alias) {
            if (! in_array($alias, $aliases, true)) {
                $aliases[] = $alias;
            }
        }

        return $aliases;
    }

    /**
     * Every rule name: the configured ones and those LaraFire added later.
     *
     * @return list<string>
     */
    public function ruleNames(): array
    {
        return array_values(array_unique(array_merge(
            array_keys((array) config('firewall.middleware', [])),
            array_diff(RuleDefaults::ADDED, ['headers', 'behavior']),
            ['behavior'],
        )));
    }

    /**
     * Merge rule settings: nested settings merge key by key, lists (patterns, paths) are replaced whole.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    public static function mergeRule(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key]) && ! array_is_list($value) && ! array_is_list($base[$key])) {
                $base[$key] = self::mergeRule($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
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
     * @return array<string, bool>
     */
    public function channels(): array
    {
        $configured = (array) config('firewall.channels', []);
        $base = [];

        foreach ($configured as $name => $enabled) {
            $base[strtolower((string) $name)] = (bool) $enabled;
        }

        if ($base === []) {
            $base = [
                'web' => true,
                'mobile' => true,
                'api' => true,
            ];
        }

        $override = FirewallSetting::getValue('channels');

        if (is_array($override)) {
            foreach ($override as $name => $enabled) {
                $base[strtolower((string) $name)] = (bool) $enabled;
            }
        }

        return $base;
    }

    /**
     * @return list<string>
     */
    public function middlewareGroups(): array
    {
        return array_values(array_filter(array_map(
            static fn ($group): string => trim((string) $group),
            (array) config('firewall.middleware_groups', ['web', 'mobile', 'api'])
        )));
    }

    public function channelEnabled(string $channel): bool
    {
        $channels = $this->channels();
        $key = strtolower(trim($channel));

        if ($key === '') {
            $key = 'web';
        }

        if (array_key_exists($key, $channels)) {
            return (bool) $channels[$key];
        }

        // Channel not in the configured list — still protect by default.
        return $this->unknownChannelsPolicy() !== 'skip';
    }

    /**
     * protect = scan unknown channels; skip = bypass WAF for unlisted names.
     */
    public function unknownChannelsPolicy(): string
    {
        $stored = FirewallSetting::getValue('unknown_channels');
        $fromDb = is_array($stored) ? ($stored['mode'] ?? null) : null;
        $policy = strtolower((string) ($fromDb ?: config('firewall.unknown_channels', 'protect')));

        return in_array($policy, ['protect', 'skip'], true) ? $policy : 'protect';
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
            return larafire_t('Unknown');
        }

        $labels = (array) config('firewall.rule_labels', []) + RuleDefaults::labels();

        return larafire_t((string) ($labels[$name] ?? strtoupper($name)));
    }

    /**
     * @return array<string, string>
     */
    public function ruleLabels(): array
    {
        return array_map(
            static fn ($label): string => larafire_t((string) $label),
            (array) config('firewall.rule_labels', []) + RuleDefaults::labels()
        );
    }

    /**
     * @return list<array{action: string, match_type: string, pattern: string, name: string}>
     */
    /**
     * Enabled DB rules of a group; with $channel, only those for every channel or that one.
     *
     * @return list<array{action: string, match_type: string, pattern: string, name: string, channels: ?list<string>}>
     */
    public function databaseRulesFor(string $group, ?string $channel = null): array
    {
        $now = time();
        $rules = array_values(array_filter(
            FirewallRule::cachedEnabledByGroup()[$group] ?? [],
            static fn (array $rule): bool => FirewallRule::isLive($rule, $now),
        ));

        if ($channel === null) {
            return $rules;
        }

        return array_values(array_filter($rules, static fn (array $rule): bool => FirewallRule::rowAppliesTo($rule, $channel)));
    }

    /**
     * Every channel name LaraFire knows: config + Settings (custom ones included), on or off.
     *
     * @return list<string>
     */
    public function channelNames(): array
    {
        return array_keys($this->channels());
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function applyDatabaseRules(string $name, array $config, ?string $channel = null): array
    {
        // Rules limited to other channels don't count here. When none apply to this channel,
        // the built-in patterns protect it (a group's rules never leave a channel unprotected).
        $rules = $this->databaseRulesFor($name, $channel);

        if ($name === FirewallRule::GROUP_CUSTOM) {
            $config['rules'] = $rules;

            return $config;
        }

        if ($rules === []) {
            return $config;
        }

        $block = array_values(array_filter($rules, fn (array $rule): bool => ($rule['action'] ?? '') === FirewallRule::ACTION_BLOCK));
        $allow = array_values(array_filter($rules, fn (array $rule): bool => ($rule['action'] ?? '') === FirewallRule::ACTION_ALLOW));

        if (in_array($name, ['xss', 'sqli', 'lfi', 'php', 'session', 'rfi'], true)) {
            $config['patterns'] = $this->rulesToRegexList($block);

            // Which rule each pattern came from: a match is logged against it and counted.
            $config['pattern_rules'] = [];
            foreach ($block as $rule) {
                if (($compiled = $this->compileRuleToRegex($rule)) !== null && ! empty($rule['id'])) {
                    $config['pattern_rules'][$compiled] ??= (int) $rule['id'];
                }
            }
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
