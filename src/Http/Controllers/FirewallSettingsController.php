<?php

namespace Larafire\Http\Controllers;

use Larafire\Support\FirewallAccess;

use Larafire\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Validation\Rule;
use Larafire\Support\FirewallMailer;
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
    /**
     * Rules set up on the Protection page, outside the profiles.
     *
     * @var list<string>
     */
    public const PROTECTION_PAGE_RULES = ['country', 'vpn', 'challenge', 'asn', 'threat'];

    /**
     * Save some of a rule's settings, keeping the rest of what is saved for it.
     *
     * @param  array<string, mixed>  $values
     */
    public static function saveRule(string $name, array $values): void
    {
        $saved = FirewallSetting::getValue('middleware.'.$name);

        FirewallSetting::putValue('middleware.'.$name, array_replace(is_array($saved) ? $saved : [], $values));
    }

    public function index(FirewallConfig $config, FirewallReportService $reports, LarafireUpdateService $updates): View
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $middleware = (array) config('firewall.middleware', []);
        $overrides = [];

        // Rules with their own card on the Protection page stay off this list.
        $ruleNames = array_values(array_diff($config->ruleNames(), self::PROTECTION_PAGE_RULES));

        foreach (array_merge(['country', 'vpn'], $ruleNames) as $name) {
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
        foreach ($ruleNames as $name) {
            $saved = FirewallSetting::getValue('middleware.'.$name);
            $customRules[$name] = (bool) (is_array($saved) && array_key_exists('enabled', $saved)
                ? $saved['enabled']
                : ($middleware[$name]['enabled'] ?? \Larafire\Support\RuleDefaults::for($name)['enabled'] ?? false));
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

        $api = FirewallSetting::getValue('api');

        return view('firewall::settings', [
            'alerts' => app(\Larafire\Services\AlertDispatcher::class)->settings(),
            'alertDelivery' => app(\Larafire\Services\AlertDispatcher::class)->delivery(),
            'proxies' => app(\Larafire\Services\TrustedProxies::class)->settings(),
            'proxyCheck' => app(\Larafire\Services\TrustedProxies::class)->diagnose(request()),
            'failMode' => $config->failMode(),
            'retentionDays' => $config->logRetentionDays(),
            'apiInfo' => is_array($api) && ! empty($api['token_hash']) ? $api : (config('firewall.api.token') ? ['hint' => 'FIREWALL_API_TOKEN (.env)', 'env' => true] : null),
            'apiEnabled' => (bool) config('firewall.api.enabled', true),
            'apiToken' => session('larafire_api_token'),
            'apiHostGuards' => \Larafire\Support\HostApiTokens::guards(),
            'apiHostNarrowed' => \Larafire\Support\HostApiTokens::accessNarrowed(),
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
            'mailDelivery' => FirewallMailer::saved(),
            'mailer' => app(FirewallMailer::class),
            'mailGateway' => app(FirewallMailer::class)->hostGateway(),
            'middleware' => $overrides,
            'ruleLabels' => $config->ruleLabels(),
            'channels' => $channels,
            'customChannelNames' => $customChannelNames,
            'unknownChannels' => $config->unknownChannelsPolicy(),
            'reportScheduleEnabled' => $report['schedule_enabled'],
            'reportStyle' => $reports->reportStyle(),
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

    public function update(UpdateFirewallSettingsRequest $request, FirewallReportService $reports): RedirectResponse|JsonResponse
    {
        \Larafire\Support\Tenancy::abortUnlessCentral(); // settings are shared by every tenant
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $data = $request->validated();
        $middlewareInput = (array) ($data['middleware'] ?? []);

        // For the audit log: the settings as they were.
        FirewallSetting::forgetCache();
        $before = FirewallSetting::cached();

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

            self::saveRule((string) $name, ['enabled' => (bool) ($settings['enabled'] ?? false)]);
        }

        $countryMode = (string) ($data['country_mode'] ?? 'disabled');
        $countryEnabled = $countryMode !== 'disabled'
            && (bool) data_get($middlewareInput, 'country.enabled', true);

        self::saveRule('country', [
            'enabled' => $countryEnabled,
            'mode' => $countryMode,
            'block' => $this->parseCountryCodes((string) ($data['country_block'] ?? '')),
            'allow' => $this->parseCountryCodes((string) ($data['country_allow'] ?? '')),
            'block_unknown' => (bool) ($data['country_block_unknown'] ?? false),
        ]);

        self::saveRule('vpn', [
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

        if (array_key_exists('mail_source', $data) && $data['mail_source'] !== null) {
            FirewallSetting::putValue('mail.delivery', $this->mailDelivery($data));
        }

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

        if (! empty($data['report_style'])) {
            $reports->saveReportStyle((string) $data['report_style']);
        }

        if (array_key_exists('fail_mode', $data) && $data['fail_mode'] !== null) {
            FirewallSetting::putValue('fail_mode', ['value' => (string) $data['fail_mode']]);
        }

        if (array_key_exists('log_retention_days', $data) && $data['log_retention_days'] !== null) {
            FirewallSetting::putValue('log.retention', ['days' => (int) $data['log_retention_days']]);
        }

        if ($request->has('proxies.mode')) {
            $mode = (string) ($data['proxies']['mode'] ?? 'app');
            $list = \Larafire\Services\TrustedProxies::parse((string) ($data['proxies']['list'] ?? ''));
            FirewallSetting::putValue('proxies', [
                'mode' => $mode === 'list' && $list === [] ? 'app' : $mode,
                'proxies' => $list,
                'header' => (string) ($data['proxies']['header'] ?? 'x-forwarded-for'),
            ]);
        }

        if ($request->has('alerts')) {
            FirewallSetting::putValue('alerts', $this->alertSettings((array) ($data['alerts'] ?? [])));
        }

        // Every worker must see the new settings at once, not when its cache expires.
        FirewallSetting::forgetCache();
        \Larafire\Models\FirewallRule::forgetCache();

        [$was, $now] = \Larafire\Models\FirewallAuditLog::diff($before, FirewallSetting::cached());
        if ($now !== [] || $was !== []) {
            \Larafire\Models\FirewallAuditLog::record('settings.updated', 'Settings changed: '.implode(', ', array_slice(array_keys($now + $was), 0, 12)), 'settings', null, $was, $now);
        }

        if ($request->expectsJson()) {
            // The save window reloads the page afterwards; the message shows there.
            session()->flash('success', larafire_t('Firewall settings updated.'));

            return response()->json(['saved' => true, 'health' => route('admin.firewall.settings.health')]);
        }

        return redirect()
            ->route('admin.firewall.settings.index')
            ->with('success', larafire_t('Firewall settings updated.'));
    }

    /**
     * Fresh read of the saved settings, for the save window's last step: answers only once
     * LaraFire runs again with the new values (a new request, so nothing stale in memory).
     */
    public function health(Request $request, FirewallConfig $config): JsonResponse
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        // Keep the "settings updated" message for the page the save window reloads.
        if ($request->hasSession()) {
            $request->session()->reflash();
        }

        $checks = [];
        foreach ($config->ruleNames() as $name) {
            try {
                $checks[$name] = $config->middlewareEnabled($name);
            } catch (\Throwable) {
                $checks[$name] = false;
            }
        }

        $cacheOk = true;
        try {
            $key = 'larafire:health:'.bin2hex(random_bytes(4));
            \Illuminate\Support\Facades\Cache::put($key, 1, 10);
            $cacheOk = \Illuminate\Support\Facades\Cache::pull($key) === 1;
        } catch (\Throwable) {
            $cacheOk = false;
        }

        $profile = $config->profile();

        return response()->json([
            'online' => $cacheOk,
            'enabled' => $config->enabled(),
            'profile' => ProtectionProfiles::all()[$profile]['label'] ?? ucfirst($profile),
            'checks' => count(array_filter($checks)),
            'version' => LarafireVersion::current(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function parseCountryCodes(string $raw): array
    {
        // Codes ("CN, RU KP") and country names ("Bangladesh"), in English or the LaraFire language.
        return \Larafire\Support\Countries::parse($raw);
    }

    /**
     * Send a short test email with the delivery settings in the form, saved or not.
     */
    public function testMail(Request $request, FirewallReportService $reports): RedirectResponse
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $data = $request->validate([
            'mail_source' => ['required', Rule::in(FirewallMailer::SOURCES)],
            'smtp_host' => ['nullable', 'string', 'max:255'],
            'smtp_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['nullable', Rule::in(FirewallMailer::ENCRYPTIONS)],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'smtp_from_address' => ['nullable', 'email', 'max:255'],
            'smtp_from_name' => ['nullable', 'string', 'max:100'],
            'notify_mail_to' => ['nullable', 'string', 'max:1000'],
        ]);

        $back = redirect()->route('admin.firewall.settings.index')->withInput($request->except('smtp_password'));
        $invalid = [];
        $recipients = FirewallReportService::parseEmails((string) ($data['notify_mail_to'] ?? ''), $invalid);
        $recipients = $recipients !== [] ? $recipients : $reports->recipients();

        if ($recipients === []) {
            return $back->with('error', larafire_t('Add at least one recipient before sending a test email.'));
        }

        $mailer = new FirewallMailer($this->mailDelivery($data));

        if (! $mailer->canSend()) {
            return $back->with('error', $mailer->describe());
        }

        $mail = (new class extends Mailable {})
            ->subject('[Firewall] Test email')
            ->html('<p>'.e(larafire_t('This test email from LaraFire arrived, so reports and alerts can be sent with: :mailer', ['mailer' => $mailer->describe()])).'</p>')
            ->to($recipients);

        $mailer->prepare($mail);

        try {
            $mail->send(app('mail.manager'));
        } catch (\Throwable $exception) {
            return $back->with('error', larafire_t('Test email failed: :error', ['error' => $exception->getMessage()]));
        }

        if ($mailer->onlyLogs()) {
            return $back->with('success', larafire_t('Test email written to the mail log, not sent: the mailer is :mailer.', ['mailer' => (string) $mailer->resolve()['mailer']]));
        }

        return $back->with('success', larafire_t('Test email sent to :recipients with :mailer.', ['recipients' => implode(', ', $recipients), 'mailer' => $mailer->describe()]));
    }

    /**
     * Alert channel settings from the form. Blank secrets keep the saved ones; secrets are
     * stored encrypted ("enc:…").
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function alertSettings(array $input): array
    {
        $saved = FirewallSetting::getValue('alerts');
        $saved = is_array($saved) ? $saved : [];
        $channels = [];

        foreach (\Larafire\Services\AlertDispatcher::CHANNELS as $name) {
            $in = (array) ($input['channels'][$name] ?? []);
            $old = (array) ($saved['channels'][$name] ?? []);
            $row = ['enabled' => (bool) ($in['enabled'] ?? false)];

            foreach (['url', 'token', 'secret'] as $secret) {
                $value = trim((string) ($in[$secret] ?? ''));
                $row[$secret] = $value !== '' ? 'enc:'.\Illuminate\Support\Facades\Crypt::encryptString($value) : (string) ($old[$secret] ?? '');
            }

            $row['chat_id'] = trim((string) ($in['chat_id'] ?? ($old['chat_id'] ?? '')));
            $channels[$name] = $row;
        }

        $events = [];
        foreach (['attack', 'ban', 'failure', 'lockdown'] as $event) {
            $events[$event] = (bool) ($input['events'][$event] ?? false);
        }

        return [
            'min_level' => (string) ($input['min_level'] ?? 'low'),
            'throttle_minutes' => (int) ($input['throttle_minutes'] ?? 15),
            'max_per_hour' => (int) ($input['max_per_hour'] ?? 30),
            'delivery' => in_array($input['delivery'] ?? null, \Larafire\Services\AlertDispatcher::DELIVERY, true) ? (string) $input['delivery'] : 'auto',
            'events' => $events,
            'channels' => $channels,
        ];
    }

    /**
     * Send a test message to every alert channel that is on (saved settings).
     */
    public function testAlert(\Larafire\Services\AlertDispatcher $alerts): RedirectResponse
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $results = $alerts->test();

        if ($results === []) {
            return redirect()->route('admin.firewall.settings.index')->with('error', larafire_t('No alert channel is on. Turn one on and save first.'));
        }

        $failed = array_filter($results, static fn (string $r): bool => $r !== 'ok');
        $lines = implode(' · ', array_map(static fn ($c, $r): string => ucfirst((string) $c).': '.($r === 'ok' ? larafire_t('sent') : $r), array_keys($results), $results));

        return redirect()->route('admin.firewall.settings.index')->with($failed === [] ? 'success' : 'error', larafire_t('Test alert: :result', ['result' => $lines]));
    }

    /**
     * Download settings, rules and IP lists as one JSON file.
     */
    public function backup(\Larafire\Services\FirewallBackup $backup): \Symfony\Component\HttpFoundation\Response
    {
        \Larafire\Support\Tenancy::abortUnlessCentral(); // settings are shared by every tenant
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        \Larafire\Models\FirewallAuditLog::record('backup.downloaded', 'Configuration backup downloaded', 'backup');

        return response((string) json_encode($backup->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="larafire-backup-'.now()->format('Ymd-His').'.json"',
        ]);
    }

    public function restore(Request $request, \Larafire\Services\FirewallBackup $backup): RedirectResponse
    {
        \Larafire\Support\Tenancy::abortUnlessCentral(); // settings are shared by every tenant
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $request->validate(['backup' => ['required', 'file', 'max:10240']]);
        $data = json_decode((string) file_get_contents($request->file('backup')->getRealPath()), true);

        try {
            $result = $backup->restore(is_array($data) ? $data : []);
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('admin.firewall.settings.index')->withErrors(['backup' => larafire_t('This is not a LaraFire backup file.')]);
        }

        return redirect()->route('admin.firewall.settings.index')->with('success', larafire_t('Backup restored: :settings settings, :rules rules and :ips IPs added.', [
            'settings' => $result['settings'], 'rules' => $result['rules']['created'], 'ips' => $result['ips'],
        ]));
    }

    /**
     * Create (or replace) the management API token, or turn the API off. The token is shown once;
     * only its hash is stored.
     */
    /**
     * Settings → MCP server: on or off, read-only, its channels (HTTP, stdio, WAF inspection) and monitoring.
     */
    public function mcp(Request $request): RedirectResponse
    {
        abort_unless(\Larafire\Support\FirewallAccess::check($request->user(), 'Edit Firewall Settings'), 403);
        \Larafire\Support\Tenancy::abortUnlessCentral();

        if ($request->input('action') === 'clear_activity') {
            $deleted = \Larafire\Mcp\McpMonitor::clear();
            \Larafire\Models\FirewallAuditLog::record('mcp.activity_cleared', 'MCP activity cleared ('.$deleted.' entries)');

            return redirect()->to(route('admin.firewall.settings.index').'#lf-mcp')->with('success', larafire_t('MCP activity cleared.'));
        }

        if ($request->input('action') === 'tools') {
            $all = array_keys(\Larafire\Mcp\McpTools::all());
            $before = \Larafire\Support\LarafireMcp::disabledTools();
            $enabled = array_values(array_intersect($all, array_map('strval', (array) $request->input('tools', []))));
            \Larafire\Support\LarafireMcp::saveTools($enabled);
            $after = \Larafire\Support\LarafireMcp::disabledTools();

            if ($before !== $after) {
                \Larafire\Models\FirewallAuditLog::record('mcp.tools', 'MCP tools: '.count($enabled).' of '.count($all).' on', 'settings', null, ['disabled' => $before], ['disabled' => $after]);
            }

            return redirect()->to(route('admin.firewall.settings.index').'#lf-mcp')->with('success', larafire_t('MCP tools saved.'));
        }

        $before = \Larafire\Support\LarafireMcp::values() + ['waf' => \Larafire\Support\LarafireMcp::wafChannel()];
        $after = [];
        foreach (array_keys(\Larafire\Support\LarafireMcp::SWITCHES) as $switch) {
            $after[$switch] = $request->boolean($switch);
        }
        \Larafire\Support\LarafireMcp::save($after);
        $after['waf'] = $request->boolean('waf');
        if ($after['waf'] !== $before['waf']) {
            \Larafire\Support\LarafireMcp::saveWafChannel($after['waf']);
        }

        if ($before !== $after) {
            $on = array_keys(array_filter(array_diff_key($after, ['enabled' => 1, 'read_only' => 1])));
            \Larafire\Models\FirewallAuditLog::record('mcp.updated', 'MCP server: '.($after['enabled'] ? ($after['read_only'] ? 'on, read-only' : 'on') : 'off').($on !== [] ? ' ('.implode(', ', $on).')' : ''), 'settings', null, ['mcp' => $before], ['mcp' => $after]);
        }

        return redirect()->to(route('admin.firewall.settings.index').'#lf-mcp')->with('success', larafire_t('MCP settings saved.'));
    }

    public function apiToken(Request $request): RedirectResponse
    {
        \Larafire\Support\Tenancy::abortUnlessCentral(); // settings are shared by every tenant
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        if ($request->input('action') === 'revoke') {
            FirewallSetting::putValue('api', ['token_hash' => null]);
            \Larafire\Models\FirewallAuditLog::record('api.revoked', 'API token revoked', 'api');

            return redirect()->route('admin.firewall.settings.index')->with('success', larafire_t('API token revoked. The API is off.'));
        }

        $token = 'lf_'.\Illuminate\Support\Str::random(40);
        FirewallSetting::putValue('api', ['token_hash' => hash('sha256', $token), 'created_at' => now()->toIso8601String(), 'hint' => substr($token, 0, 7).'…'.substr($token, -4)]);
        \Larafire\Models\FirewallAuditLog::record('api.token_created', 'API token created', 'api');

        return redirect()->route('admin.firewall.settings.index')->with('success', larafire_t('API token created. Copy it now; it is not shown again.'))->with('larafire_api_token', $token);
    }

    /**
     * Delivery settings from the form. A blank password keeps the saved one.
     *
     * @param  array<string, mixed>  $data
     * @return array{source: string, smtp: array<string, mixed>}
     */
    private function mailDelivery(array $data): array
    {
        $saved = FirewallMailer::saved();
        $password = (string) ($data['smtp_password'] ?? '');

        return [
            'source' => (string) $data['mail_source'],
            'smtp' => [
                'host' => trim((string) ($data['smtp_host'] ?? '')),
                'port' => (int) ($data['smtp_port'] ?? 0) ?: 587,
                'encryption' => (string) ($data['smtp_encryption'] ?? 'tls'),
                'username' => trim((string) ($data['smtp_username'] ?? '')),
                'password' => $password !== '' ? FirewallMailer::encryptPassword($password) : (string) $saved['smtp']['password'],
                'from_address' => trim((string) ($data['smtp_from_address'] ?? '')),
                'from_name' => trim((string) ($data['smtp_from_name'] ?? '')),
            ],
        ];
    }
}
