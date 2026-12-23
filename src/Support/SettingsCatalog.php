<?php

namespace Larafire\Support;

use Larafire\Http\Controllers\FirewallSettingsController;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallRule;
use Larafire\Models\FirewallSetting;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallReportService;
use Larafire\Services\TrustedProxies;

/**
 * Every setting that can be read or changed outside the Settings page, by key: used by
 * larafire:settings and the management API (/settings), and listed in the manual. Saving goes
 * to the same place as the page, clears the same caches and writes the same audit-log entry.
 */
final class SettingsCatalog
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $definitions = null;

    public function __construct(
        private readonly FirewallConfig $config,
        private readonly FirewallReportService $reports,
    ) {}

    public static function make(): self
    {
        return app(self::class);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return $this->definitions ??= $this->build();
    }

    public function has(string $key): bool
    {
        return isset($this->definitions()[$key]);
    }

    public function get(string $key): mixed
    {
        return ($this->definitions()[$key]['get'])();
    }

    /**
     * Every value, by key.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return array_map(fn (array $d) => ($d['get'])(), $this->definitions());
    }

    /**
     * What a setting accepts, without its closures: group, type, choices, min/max, help.
     *
     * @return array<string, mixed>
     */
    public function describe(string $key): array
    {
        $d = $this->definitions()[$key];

        return array_filter([
            'group' => $d['group'],
            'type' => $d['type'],
            'choices' => $d['choices'] ?? null,
            'min' => $d['min'] ?? null,
            'max' => $d['max'] ?? null,
            'help' => $d['help'],
        ], static fn ($v): bool => $v !== null);
    }

    /**
     * Turn a value into what the setting stores. Takes terminal text ("on", "CN, RU") and JSON
     * values (true, ["CN","RU"], 30) alike.
     *
     * @throws \InvalidArgumentException
     */
    public function parse(string $key, mixed $raw): mixed
    {
        $definition = $this->definitions()[$key];
        $list = static fn (mixed $value): string => is_array($value) ? implode(',', array_map('strval', $value)) : trim((string) $value);

        if (! is_scalar($raw) && ! is_array($raw) && $raw !== null) {
            throw new \InvalidArgumentException('Give a value.');
        }

        if (is_array($raw) && ! in_array($definition['type'], ['emails', 'countries', 'ips', 'tools'], true)) {
            throw new \InvalidArgumentException('A list is not allowed here. '.$definition['help']);
        }

        switch ($definition['type']) {
            case 'bool':
                $bool = is_bool($raw) ? $raw : filter_var(trim((string) $raw), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($bool === null || $raw === null || $raw === '') {
                    throw new \InvalidArgumentException('"'.$raw.'" is not on or off.');
                }

                return $bool;

            case 'choice':
                $raw = strtolower(trim((string) $raw));
                if (! in_array($raw, $definition['choices'], true)) {
                    throw new \InvalidArgumentException('"'.$raw.'" is not one of: '.implode(', ', $definition['choices']).'.');
                }

                return $raw;

            case 'int':
                $raw = is_int($raw) ? (string) $raw : trim((string) $raw);
                if (! preg_match('/^\d+$/', $raw) || (int) $raw < $definition['min'] || (int) $raw > $definition['max']) {
                    throw new \InvalidArgumentException('Use a whole number from '.$definition['min'].' to '.$definition['max'].'.');
                }

                return (int) $raw;

            case 'emails':
                $invalid = [];
                $emails = FirewallReportService::parseEmails($list($raw), $invalid);
                if ($invalid !== []) {
                    throw new \InvalidArgumentException('Not a valid email address: '.implode(', ', $invalid));
                }

                return $emails;

            case 'countries':
                $raw = $list($raw);

                return $raw === '' || $raw === '-' ? [] : Countries::parse($raw);

            case 'tools':
                $raw = strtolower($list($raw));
                $presets = LarafireMcp::presets();
                if (isset($presets[$raw])) {
                    return $presets[$raw];
                }
                $names = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $raw) ?: []), static fn (string $t): bool => $t !== '' && $t !== '-'));
                $unknown = array_diff($names, $presets['all']);
                if ($unknown !== []) {
                    throw new \InvalidArgumentException('Unknown tool: '.implode(', ', $unknown).'. Use tool names, or look, operations or all.');
                }

                return array_values(array_unique($names));

            case 'ips':
                $raw = $list($raw);
                foreach (preg_split('/[\s,]+/', $raw) ?: [] as $item) {
                    if (trim($item) !== '' && $item !== '-' && ! Security\IpRangeSet::isIpOrRange(trim($item))) {
                        throw new \InvalidArgumentException(trim($item).' is not an IP address or range.');
                    }
                }

                return TrustedProxies::parse($raw === '-' ? '' : $raw);
        }

        return $raw;
    }

    /**
     * Check every change first, then save them all: one bad value saves nothing.
     *
     * @param  array<string, mixed>  $changes  key => raw value
     * @return array{changed: array<string, array{old: mixed, new: mixed}>, notes: list<string>}
     *
     * @throws SettingsValidationException
     */
    public function change(array $changes, string $source): array
    {
        $errors = [];
        $values = [];

        foreach ($changes as $key => $raw) {
            $key = (string) $key;

            if (! $this->has($key)) {
                $errors[$key] = 'Unknown setting.';

                continue;
            }

            try {
                $values[$key] = $this->parse($key, $raw);
            } catch (\InvalidArgumentException $exception) {
                $errors[$key] = $exception->getMessage();
            }
        }

        if ($errors !== []) {
            throw new SettingsValidationException($errors);
        }

        FirewallSetting::forgetCache();
        $before = FirewallSetting::cached();
        $changed = [];
        $notes = [];

        foreach ($values as $key => $value) {
            $definition = $this->definitions()[$key];
            $old = ($definition['get'])();
            ($definition['set'])($value);
            FirewallSetting::forgetCache();
            $changed[$key] = ['old' => $old, 'new' => ($definition['get'])()];

            if (isset($definition['note']) && ($note = ($definition['note'])()) !== null) {
                $notes[] = $note;
            }
        }

        // Every worker must see the change at once, as when saving the page.
        FirewallSetting::forgetCache();
        FirewallRule::forgetCache();
        app()->forgetInstance('larafire.locale');

        [$was, $now] = FirewallAuditLog::diff($before, FirewallSetting::cached());
        if ($now !== [] || $was !== []) {
            FirewallAuditLog::record('settings.updated', 'Settings changed '.$source.': '.implode(', ', array_keys($values)), 'settings', null, $was, $now);
        }

        return ['changed' => $changed, 'notes' => array_values(array_unique($notes))];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function build(): array
    {
        $config = $this->config;
        $reports = $this->reports;

        $bool = fn (string $group, callable $get, callable $set, string $help = ''): array => [
            'group' => $group, 'type' => 'bool', 'hint' => 'on|off', 'get' => $get, 'set' => $set, 'help' => $help ?: 'On or off (true / false).',
        ];
        $choice = fn (string $group, array $choices, callable $get, callable $set): array => [
            'group' => $group, 'type' => 'choice', 'choices' => array_values($choices), 'hint' => count($choices) > 8 ? 'language code' : implode('|', $choices),
            'get' => $get, 'set' => $set, 'help' => 'One of: '.implode(', ', $choices).'.',
        ];
        $rule = fn (string $name): array => (array) $config->middleware($name);
        $presetNote = fn (): ?string => ProtectionProfiles::isPreset($config->profile())
            ? 'The '.$config->profile().' profile manages the rule switches: set profile to custom for them to take effect.'
            : null;

        $d = [];

        // General
        $d['enabled'] = $bool('General', fn () => $config->enabled(), fn (bool $v) => FirewallSetting::putValue('enabled', ['value' => $v]), 'The firewall switch: on protects the site, off lets every request through.');
        $d['profile'] = $choice('General', ProtectionProfiles::keys(), fn () => $config->profile(), fn (string $v) => FirewallSetting::putValue('profile', ['value' => $v]));
        $d['fail_mode'] = $choice('General', ['open', 'closed'], fn () => $config->failMode(), fn (string $v) => FirewallSetting::putValue('fail_mode', ['value' => $v]));
        $d['locale'] = $choice('General', array_merge(['auto'], array_keys(Languages::ALL)),
            fn () => (string) (data_get(FirewallSetting::getValue('locale'), 'value') ?: config('firewall.languages.default', 'en')),
            fn (string $v) => FirewallSetting::putValue('locale', ['value' => $v]));
        $d['traffic.track'] = $bool('General', fn () => $config->trafficTracking(), fn (bool $v) => FirewallSetting::putValue('traffic.track', ['value' => $v]), 'Count every request for the traffic charts.');
        $d['log.retention'] = [
            'group' => 'General', 'type' => 'int', 'min' => 0, 'max' => 3650, 'hint' => 'days, 0 = keep',
            'get' => fn () => $config->logRetentionDays(),
            'set' => fn (int $v) => FirewallSetting::putValue('log.retention', ['days' => $v]),
            'help' => 'Days to keep attack logs (0 keeps them forever).',
        ];

        // Channels
        foreach (array_keys($config->channels()) as $channel) {
            $d['channel.'.$channel] = $bool('Channels', fn () => (bool) ($config->channels()[$channel] ?? false), function (bool $v) use ($channel, $config): void {
                $channels = $config->channels();
                $channels[$channel] = $v;
                FirewallSetting::putValue('channels', $channels);
            }, 'Protect requests on the '.$channel.' channel.');
        }
        $d['channel.unknown'] = $choice('Channels', ['protect', 'skip'], fn () => $config->unknownChannelsPolicy(),
            fn (string $v) => FirewallSetting::putValue('unknown_channels', ['mode' => $v]));

        // Detection rules (Custom profile)
        foreach (array_diff($config->ruleNames(), ['country', 'vpn']) as $name) {
            $d['rule.'.$name] = $bool('Detection rules (Custom profile)', fn () => $config->middlewareEnabled($name),
                fn (bool $v) => FirewallSettingsController::saveRule($name, ['enabled' => $v]), 'Turn the '.$name.' check on or off (Custom profile).') + ['note' => $presetNote];
        }

        // Country & VPN
        $d['country.mode'] = $choice('Country & VPN', ['disabled', 'blocklist', 'allowlist'], fn () => (string) ($rule('country')['mode'] ?? 'disabled'),
            fn (string $v) => FirewallSettingsController::saveRule('country', ['mode' => $v, 'enabled' => $v !== 'disabled']));
        foreach (['block' => 'Countries to block', 'allow' => 'Countries to allow'] as $list => $help) {
            $d['country.'.$list] = [
                'group' => 'Country & VPN', 'type' => 'countries', 'hint' => 'codes or names, - to clear',
                'get' => fn () => array_values((array) ($rule('country')[$list] ?? [])),
                'set' => fn (array $v) => FirewallSettingsController::saveRule('country', [$list => $v]),
                'help' => $help.': country codes or names, as a list or comma-separated, e.g. "CN, RU" ([] or - clears it).',
            ];
        }
        $d['country.block_unknown'] = $bool('Country & VPN', fn () => (bool) ($rule('country')['block_unknown'] ?? false),
            fn (bool $v) => FirewallSettingsController::saveRule('country', ['block_unknown' => $v]), 'Block visitors whose country cannot be found.');
        $d['vpn'] = $bool('Country & VPN', fn () => $config->middlewareEnabled('vpn'), fn (bool $v) => FirewallSettingsController::saveRule('vpn', ['enabled' => $v]), 'The VPN / proxy check.');
        foreach (['block_vpn' => 'VPN', 'block_proxy' => 'proxy', 'block_hosting' => 'hosting / data-centre'] as $option => $what) {
            $d['vpn.'.$option] = $bool('Country & VPN', fn () => (bool) ($rule('vpn')[$option] ?? false),
                fn (bool $v) => FirewallSettingsController::saveRule('vpn', [$option => $v]), 'Block '.$what.' addresses.');
        }

        // Email & reports
        $d['notify.mail'] = $bool('Email & reports', fn () => (bool) $config->mailNotifications()['enabled'], function (bool $v) use ($config): void {
            FirewallSetting::putValue('notifications.mail', ['enabled' => $v, 'to' => $config->mailNotifications()['to']]);
        }, 'Email alerts on attacks.');
        $d['notify.to'] = [
            'group' => 'Email & reports', 'type' => 'emails', 'hint' => 'a@x.com, b@y.com',
            'get' => fn () => $config->mailNotifications()['to'],
            'set' => fn (array $v) => FirewallSetting::putValue('notifications.mail', ['enabled' => (bool) $config->mailNotifications()['enabled'], 'to' => $v]),
            'help' => 'Recipients of alerts and reports, as a list or comma-separated.',
        ];
        $d['report.schedule'] = $bool('Email & reports', fn () => $reports->reportSettings()['schedule_enabled'], function (bool $v) use ($reports): void {
            $reports->saveReportSettings(['schedule_enabled' => $v, 'schedules' => $reports->reportSettings()['schedules']]);
        }, 'Send the scheduled report emails.');
        $d['report.style'] = $choice('Email & reports', FirewallReportService::STYLES, fn () => $reports->reportStyle(), fn (string $v) => $reports->saveReportStyle($v));

        // Interface
        $d['ui.theme'] = $bool('Interface', fn () => (bool) data_get(FirewallSetting::getValue('ui.theme'), 'value', false),
            fn (bool $v) => FirewallSetting::putValue('ui.theme', ['value' => $v]), 'Use LaraFire’s own theme on the admin pages.');
        $d['ui.launcher'] = $bool('Interface', fn () => AdminLauncher::enabled(),
            fn (bool $v) => FirewallSetting::putValue('ui.launcher', ['value' => $v, 'position' => AdminLauncher::position()]), 'Show the corner button that opens the firewall.');
        $d['ui.launcher_position'] = $choice('Interface', AdminLauncher::POSITIONS, fn () => AdminLauncher::position(),
            fn (string $v) => FirewallSetting::putValue('ui.launcher', ['value' => AdminLauncher::enabled(), 'position' => $v]));

        // Trusted proxies
        $proxies = fn (): array => app(TrustedProxies::class)->settings();
        $d['proxies.mode'] = $choice('Trusted proxies', TrustedProxies::MODES, fn () => $proxies()['mode'],
            fn (string $v) => FirewallSetting::putValue('proxies', ['mode' => $v === 'list' && $proxies()['proxies'] === [] ? 'app' : $v] + $proxies()));
        $d['proxies.list'] = [
            'group' => 'Trusted proxies', 'type' => 'ips', 'hint' => 'IPs / CIDR, - to clear',
            'get' => fn () => $proxies()['proxies'],
            'set' => fn (array $v) => FirewallSetting::putValue('proxies', ['mode' => $v === [] && $proxies()['mode'] === 'list' ? 'app' : $proxies()['mode'], 'proxies' => $v, 'header' => $proxies()['header']]),
            'help' => 'Proxy IPs or ranges, as a list or comma-separated (used when proxies.mode is list).',
        ];
        $d['proxies.header'] = $choice('Trusted proxies', TrustedProxies::HEADERS, fn () => $proxies()['header'],
            fn (string $v) => FirewallSetting::putValue('proxies', ['header' => $v] + $proxies()));

        // MCP server
        $d['mcp.enabled'] = $bool('MCP server', fn () => LarafireMcp::enabled(), fn (bool $v) => LarafireMcp::save(['enabled' => $v]), 'The MCP server for AI assistants.');
        $d['mcp.read_only'] = $bool('MCP server', fn () => LarafireMcp::readOnly(), fn (bool $v) => LarafireMcp::save(['read_only' => $v]), 'AI assistants may look but not change anything.');
        $d['mcp.http'] = $bool('MCP server', fn () => LarafireMcp::httpEnabled(), fn (bool $v) => LarafireMcp::save(['http' => $v]), 'The HTTP channel, for assistants on other machines.');
        $d['mcp.stdio'] = $bool('MCP server', fn () => LarafireMcp::stdioEnabled(), fn (bool $v) => LarafireMcp::save(['stdio' => $v]), 'The stdio channel (php artisan larafire:mcp), for assistants on this server.');
        $d['mcp.tools'] = [
            'group' => 'MCP server', 'type' => 'tools', 'hint' => 'tool names, or look | operations | all',
            'get' => fn () => array_values(array_diff(array_keys(\Larafire\Mcp\McpTools::all()), LarafireMcp::disabledTools())),
            'set' => fn (array $v) => LarafireMcp::saveTools($v),
            'help' => 'The tools assistants may use; the others are hidden from them.',
        ];
        $d['mcp.monitor'] = $bool('MCP server', fn () => LarafireMcp::monitored(), fn (bool $v) => LarafireMcp::save(['monitor' => $v]), 'Record every MCP request and refused connection.');

        return $d;
    }
}
