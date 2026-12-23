<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Http\Controllers\FirewallSettingsController;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallRule;
use Larafire\Models\FirewallSetting;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallReportService;
use Larafire\Services\TrustedProxies;
use Larafire\Support\AdminLauncher;
use Larafire\Support\Countries;
use Larafire\Support\Languages;
use Larafire\Support\ProtectionProfiles;

/**
 * The Settings page in the terminal: show every setting, read one, or change one. Saves to the same
 * place as the page, clears the same caches and writes the same audit-log entry.
 *
 *   php artisan larafire:settings
 *   php artisan larafire:settings get profile
 *   php artisan larafire:settings set profile standard
 *   php artisan larafire:settings set country.block "CN, RU"
 */
class SettingsCommand extends Command
{
    use Concerns\RespectsCliMode;

    protected $signature = 'larafire:settings
                            {action=show : show, get or set}
                            {key? : A setting key (larafire:settings lists them)}
                            {value? : The new value, for set (on/off, a choice, a number or a comma-separated list)}
                            {--json : show / get: print JSON}';

    protected $description = 'Show or change LaraFire settings from the terminal (the Settings page)';

    public function handle(FirewallConfig $config, FirewallReportService $reports): int
    {
        \Larafire\Support\Tenancy::abortUnlessCentral();

        $definitions = $this->definitions($config, $reports);
        $action = strtolower((string) $this->argument('action'));
        $key = (string) $this->argument('key');

        if ($action === 'show' || ($action === 'get' && $key === '')) {
            return $this->show($definitions);
        }

        if (! in_array($action, ['get', 'set'], true)) {
            $this->components->error('Unknown action "'.$action.'". Use show, get or set.');

            return self::INVALID;
        }

        if (! isset($definitions[$key])) {
            $this->components->error('Unknown setting "'.$key.'". Run php artisan larafire:settings to list them.');

            return self::INVALID;
        }

        $definition = $definitions[$key];

        if ($action === 'get') {
            $value = ($definition['get'])();
            $this->option('json')
                ? $this->line((string) json_encode([$key => $value]))
                : $this->line($this->display($value));

            return self::SUCCESS;
        }

        if ($this->argument('value') === null) {
            $this->components->error('Give the new value: php artisan larafire:settings set '.$key.' <value>');
            $this->line('  '.$definition['help']);

            return self::INVALID;
        }

        try {
            $value = $this->parse((string) $this->argument('value'), $definition);
        } catch (\InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());
            $this->line('  '.$definition['help']);

            return self::INVALID;
        }

        FirewallSetting::forgetCache();
        $before = FirewallSetting::cached();
        $old = ($definition['get'])();

        ($definition['set'])($value);

        // Every worker must see the change at once, as when saving the page.
        FirewallSetting::forgetCache();
        FirewallRule::forgetCache();
        app()->forgetInstance('larafire.locale');

        [$was, $now] = FirewallAuditLog::diff($before, FirewallSetting::cached());
        if ($now !== [] || $was !== []) {
            FirewallAuditLog::record('settings.updated', 'Settings changed from the terminal: '.$key, 'settings', null, $was, $now);
        }

        $this->components->twoColumnDetail($key, $this->display($old).' -> <fg=green>'.$this->display(($definition['get'])()).'</>');

        if (isset($definition['note']) && ($note = ($definition['note'])()) !== null) {
            $this->components->warn($note);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array<string, mixed>>  $definitions
     */
    private function show(array $definitions): int
    {
        if ($this->option('json')) {
            $this->line((string) json_encode(array_map(fn (array $d) => ($d['get'])(), $definitions), JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->components->info('LaraFire settings');
        $group = null;

        foreach ($definitions as $key => $definition) {
            if ($definition['group'] !== $group) {
                $group = $definition['group'];
                $this->newLine();
                $this->line('  <fg=cyan;options=bold>'.$group.'</>');
            }

            $this->components->twoColumnDetail($key.' <fg=gray>'.$definition['hint'].'</>', $this->display(($definition['get'])()));
        }

        $this->newLine();
        $this->line('  <fg=gray>Change one: php artisan larafire:settings set <key> <value>   e.g. set profile standard</>');

        return self::SUCCESS;
    }

    private function display(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'on' : 'off',
            is_array($value) => $value === [] ? '—' : implode(', ', $value),
            $value === null || $value === '' => '—',
            default => (string) $value,
        };
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function parse(string $raw, array $definition): mixed
    {
        $raw = trim($raw);

        switch ($definition['type']) {
            case 'bool':
                $bool = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($bool === null) {
                    throw new \InvalidArgumentException('"'.$raw.'" is not on or off.');
                }

                return $bool;

            case 'choice':
                $raw = strtolower($raw);
                if (! in_array($raw, $definition['choices'], true)) {
                    throw new \InvalidArgumentException('"'.$raw.'" is not one of: '.implode(', ', $definition['choices']).'.');
                }

                return $raw;

            case 'int':
                if (! preg_match('/^\d+$/', $raw) || (int) $raw < $definition['min'] || (int) $raw > $definition['max']) {
                    throw new \InvalidArgumentException('Use a whole number from '.$definition['min'].' to '.$definition['max'].'.');
                }

                return (int) $raw;

            case 'emails':
                $invalid = [];
                $emails = FirewallReportService::parseEmails($raw, $invalid);
                if ($invalid !== []) {
                    throw new \InvalidArgumentException('Not a valid email address: '.implode(', ', $invalid));
                }

                return $emails;

            case 'countries':
                return $raw === '' || $raw === '-' ? [] : Countries::parse($raw);

            case 'ips':
                $list = TrustedProxies::parse($raw === '-' ? '' : $raw);
                foreach (preg_split('/[\s,]+/', $raw) ?: [] as $item) {
                    if (trim($item) !== '' && $item !== '-' && ! \Larafire\Support\Security\IpRangeSet::isIpOrRange(trim($item))) {
                        throw new \InvalidArgumentException(trim($item).' is not an IP address or range.');
                    }
                }

                return $list;
        }

        return $raw;
    }

    /**
     * Every setting: group, type, how to read it and how to save it (as the Settings page does).
     *
     * @return array<string, array<string, mixed>>
     */
    private function definitions(FirewallConfig $config, FirewallReportService $reports): array
    {
        $bool = fn (string $group, callable $get, callable $set, string $help = ''): array => [
            'group' => $group, 'type' => 'bool', 'hint' => 'on|off', 'get' => $get, 'set' => $set, 'help' => $help ?: 'Use on or off.',
        ];
        $choice = fn (string $group, array $choices, callable $get, callable $set): array => [
            'group' => $group, 'type' => 'choice', 'choices' => $choices, 'hint' => count($choices) > 8 ? 'language code' : implode('|', $choices),
            'get' => $get, 'set' => $set, 'help' => 'One of: '.implode(', ', $choices).'.',
        ];
        $rule = fn (string $name): array => (array) $config->middleware($name);
        $presetNote = fn (): ?string => ProtectionProfiles::isPreset($config->profile())
            ? 'The '.$config->profile().' profile manages the rule switches. Run: php artisan larafire:settings set profile custom'
            : null;

        $d = [];

        // General
        $d['enabled'] = $bool('General', fn () => $config->enabled(), fn (bool $v) => FirewallSetting::putValue('enabled', ['value' => $v]));
        $d['profile'] = $choice('General', ProtectionProfiles::keys(), fn () => $config->profile(), fn (string $v) => FirewallSetting::putValue('profile', ['value' => $v]));
        $d['fail_mode'] = $choice('General', ['open', 'closed'], fn () => $config->failMode(), fn (string $v) => FirewallSetting::putValue('fail_mode', ['value' => $v]));
        $d['locale'] = $choice('General', array_merge(['auto'], array_keys(Languages::ALL)),
            fn () => (string) (data_get(FirewallSetting::getValue('locale'), 'value') ?: config('firewall.languages.default', 'en')),
            fn (string $v) => FirewallSetting::putValue('locale', ['value' => $v]));
        $d['traffic.track'] = $bool('General', fn () => $config->trafficTracking(), fn (bool $v) => FirewallSetting::putValue('traffic.track', ['value' => $v]));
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
            });
        }
        $d['channel.unknown'] = $choice('Channels', ['protect', 'skip'], fn () => $config->unknownChannelsPolicy(),
            fn (string $v) => FirewallSetting::putValue('unknown_channels', ['mode' => $v]));

        // Detection rules (Custom profile)
        foreach (array_diff($config->ruleNames(), ['country', 'vpn']) as $name) {
            $d['rule.'.$name] = $bool('Detection rules (Custom profile)', fn () => $config->middlewareEnabled($name),
                fn (bool $v) => FirewallSettingsController::saveRule($name, ['enabled' => $v]), 'Use on or off.') + ['note' => $presetNote];
        }

        // Country & VPN
        $d['country.mode'] = $choice('Country & VPN', ['disabled', 'blocklist', 'allowlist'], fn () => (string) ($rule('country')['mode'] ?? 'disabled'),
            fn (string $v) => FirewallSettingsController::saveRule('country', ['mode' => $v, 'enabled' => $v !== 'disabled']));
        foreach (['block' => 'Countries to block', 'allow' => 'Countries to allow'] as $list => $help) {
            $d['country.'.$list] = [
                'group' => 'Country & VPN', 'type' => 'countries', 'hint' => 'codes or names, - to clear',
                'get' => fn () => array_values((array) ($rule('country')[$list] ?? [])),
                'set' => fn (array $v) => FirewallSettingsController::saveRule('country', [$list => $v]),
                'help' => $help.': codes or names, comma-separated, e.g. "CN, RU" (- clears the list).',
            ];
        }
        $d['country.block_unknown'] = $bool('Country & VPN', fn () => (bool) ($rule('country')['block_unknown'] ?? false),
            fn (bool $v) => FirewallSettingsController::saveRule('country', ['block_unknown' => $v]));
        $d['vpn'] = $bool('Country & VPN', fn () => $config->middlewareEnabled('vpn'), fn (bool $v) => FirewallSettingsController::saveRule('vpn', ['enabled' => $v]));
        foreach (['block_vpn', 'block_proxy', 'block_hosting'] as $option) {
            $d['vpn.'.$option] = $bool('Country & VPN', fn () => (bool) ($rule('vpn')[$option] ?? false),
                fn (bool $v) => FirewallSettingsController::saveRule('vpn', [$option => $v]));
        }

        // Email & reports
        $d['notify.mail'] = $bool('Email & reports', fn () => (bool) $config->mailNotifications()['enabled'], function (bool $v) use ($config): void {
            FirewallSetting::putValue('notifications.mail', ['enabled' => $v, 'to' => $config->mailNotifications()['to']]);
        });
        $d['notify.to'] = [
            'group' => 'Email & reports', 'type' => 'emails', 'hint' => 'a@x.com, b@y.com',
            'get' => fn () => $config->mailNotifications()['to'],
            'set' => fn (array $v) => FirewallSetting::putValue('notifications.mail', ['enabled' => (bool) $config->mailNotifications()['enabled'], 'to' => $v]),
            'help' => 'Recipients of alerts and reports, comma-separated.',
        ];
        $d['report.schedule'] = $bool('Email & reports', fn () => $reports->reportSettings()['schedule_enabled'], function (bool $v) use ($reports): void {
            $reports->saveReportSettings(['schedule_enabled' => $v, 'schedules' => $reports->reportSettings()['schedules']]);
        });
        $d['report.style'] = $choice('Email & reports', FirewallReportService::STYLES, fn () => $reports->reportStyle(), fn (string $v) => $reports->saveReportStyle($v));

        // Interface
        $d['ui.theme'] = $bool('Interface', fn () => (bool) data_get(FirewallSetting::getValue('ui.theme'), 'value', false),
            fn (bool $v) => FirewallSetting::putValue('ui.theme', ['value' => $v]));
        $d['ui.launcher'] = $bool('Interface', fn () => AdminLauncher::enabled(),
            fn (bool $v) => FirewallSetting::putValue('ui.launcher', ['value' => $v, 'position' => AdminLauncher::position()]));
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
            'help' => 'Proxy IPs or ranges, comma-separated (used when proxies.mode is list).',
        ];
        $d['proxies.header'] = $choice('Trusted proxies', TrustedProxies::HEADERS, fn () => $proxies()['header'],
            fn (string $v) => FirewallSetting::putValue('proxies', ['header' => $v] + $proxies()));

        return $d;
    }
}
