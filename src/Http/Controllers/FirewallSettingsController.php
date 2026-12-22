<?php

namespace Larafire\Http\Controllers;

use Larafire\Support\FirewallAccess;

use Larafire\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Larafire\Http\Requests\UpdateFirewallSettingsRequest;
use Larafire\Models\FirewallSetting;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallReportService;
use Larafire\Support\ProtectionProfiles;
use Larafire\Services\LarafireUpdateService;
use Larafire\Support\LarafireVersion;

class FirewallSettingsController extends Controller
{
    public function index(FirewallConfig $config, FirewallReportService $reports, LarafireUpdateService $updates): View
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $middleware = (array) config('firewall.middleware', []);
        $overrides = [];

        foreach (array_keys($middleware) as $name) {
            $overrides[$name] = $config->middleware($name);
        }

        $mail = $config->mailNotifications();
        $country = $overrides['country'] ?? [];
        $vpn = $overrides['vpn'] ?? [];
        $channels = $config->channels();
        $report = $reports->reportSettings();

        // Surface channels seen in logs even if not preconfigured.
        try {
            $seen = \Larafire\Models\FirewallLog::query()
                ->whereNotNull('channel')
                ->distinct()
                ->orderBy('channel')
                ->pluck('channel')
                ->map(fn ($c) => strtolower((string) $c))
                ->filter()
                ->all();

            foreach ($seen as $name) {
                if (! array_key_exists($name, $channels)) {
                    $channels[$name] = $config->channelEnabled($name);
                }
            }
        } catch (\Throwable) {
            // Migrations may not have run yet.
        }

        $customChannelNames = array_values(array_diff(array_keys($channels), ['web', 'mobile', 'api']));

        // Per-rule state as saved for "custom" (config + DB override, without any preset applied).
        $customRules = [];
        foreach (array_keys($middleware) as $name) {
            $saved = FirewallSetting::getValue('middleware.'.$name);
            $customRules[$name] = (bool) (is_array($saved) && array_key_exists('enabled', $saved)
                ? $saved['enabled']
                : ($middleware[$name]['enabled'] ?? false));
        }

        try {
            $update = $updates->status();
            $updatePlan = $update['available'] ? $updates->plan() : [];
            $updateProgress = $updates->progress();
        } catch (\Throwable $e) {
            $update = ['enabled' => true, 'current' => LarafireVersion::current(), 'latest' => null, 'available' => false,
                'checked_at' => null, 'error' => $e->getMessage(), 'web_update' => false, 'dev_install' => false,
                'release_url' => null, 'compare_url' => null];
            $updatePlan = [];
            $updateProgress = ['status' => 'idle'];
        }

        return view('firewall::settings', [
            'update' => $update,
            'updatePlan' => $updatePlan,
            'updateProgress' => $updateProgress,
            'enabled' => $config->enabled(),
            'trafficTrack' => $config->trafficTracking(),
            'launcherEnabled' => \Larafire\Support\AdminLauncher::enabled(),
            'themeWanted' => \Larafire\Support\HostTheme::wanted(),
            'themeAvailable' => \Larafire\Support\HostTheme::available(),
            'themeLayoutOwn' => app(\Larafire\Support\UiLayout::class)->driver() === \Larafire\Support\UiLayout::MODE_STANDALONE,
            'launcherPosition' => \Larafire\Support\AdminLauncher::position(),
            'launcherHostMenu' => \Larafire\Support\AdminLauncher::hostMenuListsFirewall(),
            'localeSetting' => (string) (data_get(FirewallSetting::getValue('locale'), 'value') ?: config('firewall.languages.default', 'en')),
            'profile' => $config->profile(),
            'profiles' => ProtectionProfiles::all(),
            'customRules' => $customRules,
            'notifyMail' => $mail['enabled'],
            'notifyMailTo' => implode(', ', $mail['to']),
            'middleware' => $overrides,
            'ruleLabels' => $config->ruleLabels(),
            'channels' => $channels,
            'customChannelNames' => $customChannelNames,
            'unknownChannels' => $config->unknownChannelsPolicy(),
            'reportScheduleEnabled' => $report['schedule_enabled'],
            'reportSchedules' => array_map(fn (array $schedule): array => $schedule + [
                'status' => $reports->scheduleStatus($schedule),
            ], $report['schedules']),
            'reportFrequency' => $report['frequency'],
            'reportTime' => $report['time'],
            'reportDayOfWeek' => $report['day_of_week'],
            'reportPeriodDays' => $report['period_days'],
            'reportLastSentAt' => $report['last_sent_at'],
            'reportScheduleStatus' => $reports->scheduleDueStatus(),
            'reportRecipients' => $reports->recipients(),
            'countryMode' => (string) ($country['mode'] ?? 'disabled'),
            'countryBlock' => implode(', ', (array) ($country['block'] ?? [])),
            'countryAllow' => implode(', ', (array) ($country['allow'] ?? [])),
            'countryBlockUnknown' => (bool) ($country['block_unknown'] ?? false),
            'vpnBlockVpn' => (bool) ($vpn['block_vpn'] ?? true),
            'vpnBlockProxy' => (bool) ($vpn['block_proxy'] ?? true),
            'vpnBlockHosting' => (bool) ($vpn['block_hosting'] ?? false),
        ]);
    }

    public function update(UpdateFirewallSettingsRequest $request, FirewallReportService $reports): RedirectResponse
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $data = $request->validated();
        $middlewareInput = (array) ($data['middleware'] ?? []);

        FirewallSetting::putValue('enabled', ['value' => (bool) $data['enabled']]);
        FirewallSetting::putValue('traffic.track', ['value' => (bool) ($data['traffic_track'] ?? false)]);
        if ($request->has('theme')) {
            FirewallSetting::putValue('ui.theme', ['value' => (bool) ($data['theme'] ?? false)]);
        }
        FirewallSetting::putValue('ui.launcher', [
            'value' => (bool) ($data['launcher'] ?? false),
            'position' => (string) ($data['launcher_position'] ?? \Larafire\Support\AdminLauncher::position()),
        ]);

        if (! empty($data['locale'])) {
            FirewallSetting::putValue('locale', ['value' => (string) $data['locale']]);
            app()->forgetInstance('larafire.locale');
        }

        $channelInput = (array) ($data['channels'] ?? []);
        $channels = [];

        foreach ($channelInput as $name => $enabled) {
            $key = strtolower(trim((string) $name));

            if ($key === '' || ! preg_match('/^[a-z][a-z0-9_-]*$/', $key)) {
                continue;
            }

            $channels[$key] = (bool) $enabled;
        }

        // Keep defaults present even if unchecked somehow.
        foreach (['web', 'mobile', 'api'] as $default) {
            $channels[$default] = (bool) ($channels[$default] ?? false);
        }

        FirewallSetting::putValue('channels', $channels);
        FirewallSetting::putValue('unknown_channels', [
            'mode' => (string) ($data['unknown_channels'] ?? 'protect'),
        ]);

        $profile = (string) ($data['profile'] ?? ProtectionProfiles::DEFAULT);
        FirewallSetting::putValue('profile', ['value' => $profile]);

        foreach ($middlewareInput as $name => $settings) {
            // Presets own the rule toggles — only persist them in Custom so saved choices survive.
            if (in_array($name, ['country', 'vpn'], true) || ProtectionProfiles::isPreset($profile)) {
                continue;
            }

            FirewallSetting::putValue('middleware.'.$name, [
                'enabled' => (bool) ($settings['enabled'] ?? false),
            ]);
        }

        $countryMode = (string) ($data['country_mode'] ?? 'disabled');
        $countryEnabled = $countryMode !== 'disabled'
            && (bool) data_get($middlewareInput, 'country.enabled', true);

        FirewallSetting::putValue('middleware.country', [
            'enabled' => $countryEnabled,
            'mode' => $countryMode,
            'block' => $this->parseCountryCodes((string) ($data['country_block'] ?? '')),
            'allow' => $this->parseCountryCodes((string) ($data['country_allow'] ?? '')),
            'block_unknown' => (bool) ($data['country_block_unknown'] ?? false),
        ]);

        FirewallSetting::putValue('middleware.vpn', [
            'enabled' => (bool) data_get($middlewareInput, 'vpn.enabled', false),
            'block_vpn' => (bool) ($data['vpn_block_vpn'] ?? false),
            'block_proxy' => (bool) ($data['vpn_block_proxy'] ?? false),
            'block_hosting' => (bool) ($data['vpn_block_hosting'] ?? false),
        ]);

        FirewallSetting::putValue('notifications.mail', [
            'enabled' => (bool) ($data['notify_mail'] ?? false),
            'to' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) ($data['notify_mail_to'] ?? ''))
            ))),
        ]);

        $reports->saveReportSettings(! array_key_exists('schedules', $data) ? [
            // A form from before multiple schedules: its single schedule.
            'schedule_enabled' => (bool) ($data['report_schedule_enabled'] ?? false),
            'frequency' => (string) ($data['report_frequency'] ?? 'daily'),
            'time' => (string) ($data['report_time'] ?? '09:00'),
            'day_of_week' => (int) ($data['report_day_of_week'] ?? 1),
            'period_days' => (int) ($data['report_period_days'] ?? 7),
        ] : [
            'schedule_enabled' => (bool) ($data['report_schedule_enabled'] ?? false),
            'schedules' => array_map(static fn (array $schedule): array => [
                'id' => $schedule['id'] ?? null,
                'name' => $schedule['name'] ?? '',
                'enabled' => (bool) ($schedule['enabled'] ?? true),
                'frequency' => $schedule['frequency'],
                'time' => $schedule['time'],
                'day_of_week' => (int) ($schedule['day_of_week'] ?? 1),
                'period_days' => (int) $schedule['period_days'],
                'format' => $schedule['format'] ?? 'both',
                'recipients' => FirewallReportService::parseEmails((string) ($schedule['recipients'] ?? '')),
            ], array_values((array) ($data['schedules'] ?? []))),
        ]);

        return redirect()
            ->route('admin.firewall.settings.index')
            ->with('success', larafire_t('Firewall settings updated.'));
    }

    /**
     * @return list<string>
     */
    private function parseCountryCodes(string $raw): array
    {
        // Codes ("CN, RU KP") and country names ("Bangladesh"), in English or the LaraFire language.
        return \Larafire\Support\Countries::parse($raw);
    }
}
