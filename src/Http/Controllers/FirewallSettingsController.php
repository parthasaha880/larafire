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

class FirewallSettingsController extends Controller
{
    public function index(FirewallConfig $config, FirewallReportService $reports): View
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

        return view('firewall::settings', [
            'enabled' => $config->enabled(),
            'notifyMail' => $mail['enabled'],
            'notifyMailTo' => implode(', ', $mail['to']),
            'middleware' => $overrides,
            'ruleLabels' => $config->ruleLabels(),
            'channels' => $channels,
            'customChannelNames' => $customChannelNames,
            'unknownChannels' => $config->unknownChannelsPolicy(),
            'reportScheduleEnabled' => $report['schedule_enabled'],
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

        foreach ($middlewareInput as $name => $settings) {
            if (in_array($name, ['country', 'vpn'], true)) {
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

        $reports->saveReportSettings([
            'schedule_enabled' => (bool) ($data['report_schedule_enabled'] ?? false),
            'frequency' => (string) ($data['report_frequency'] ?? 'daily'),
            'time' => (string) ($data['report_time'] ?? '09:00'),
            'day_of_week' => (int) ($data['report_day_of_week'] ?? 1),
            'period_days' => (int) ($data['report_period_days'] ?? 7),
        ]);

        return redirect()
            ->route('admin.firewall.settings.index')
            ->with('success', 'Firewall settings updated.');
    }

    /**
     * @return list<string>
     */
    private function parseCountryCodes(string $raw): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (string $code): string => strtoupper(trim($code)),
            preg_split('/[\s,;]+/', $raw) ?: []
        ), static fn (string $code): bool => preg_match('/^[A-Z]{2}$/', $code) === 1)));
    }
}
