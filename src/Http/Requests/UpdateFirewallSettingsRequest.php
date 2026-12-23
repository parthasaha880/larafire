<?php

namespace Larafire\Http\Requests;

use Larafire\Support\FirewallAccess;
use Larafire\Support\ProtectionProfiles;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFirewallSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FirewallAccess::check($this->user(), 'Edit Firewall Settings');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'traffic_track' => ['nullable', 'boolean'],
            'launcher' => ['nullable', 'boolean'],
            'theme' => ['nullable', 'boolean'],
            'launcher_position' => ['nullable', Rule::in(\Larafire\Support\AdminLauncher::POSITIONS)],
            'locale' => ['nullable', Rule::in(array_merge(['auto'], array_keys(\Larafire\Support\Languages::ALL)))],
            'profile' => ['required', Rule::in(ProtectionProfiles::keys())],
            'notify_mail' => ['nullable', 'boolean'],
            'notify_mail_to' => ['nullable', 'string', 'max:1000'],
            'mail_source' => ['nullable', Rule::in(\Larafire\Support\FirewallMailer::SOURCES)],
            'smtp_host' => ['nullable', 'string', 'max:255', 'required_if:mail_source,larafire'],
            'smtp_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['nullable', Rule::in(\Larafire\Support\FirewallMailer::ENCRYPTIONS)],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'smtp_from_address' => ['nullable', 'email', 'max:255', 'required_if:mail_source,larafire'],
            'smtp_from_name' => ['nullable', 'string', 'max:100'],
            'middleware' => ['nullable', 'array'],
            'middleware.*.enabled' => ['nullable', 'boolean'],
            'fail_mode' => ['nullable', Rule::in(['open', 'closed'])],
            'log_retention_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'proxies' => ['nullable', 'array'],
            'proxies.mode' => ['nullable', Rule::in(\Larafire\Services\TrustedProxies::MODES)],
            'proxies.header' => ['nullable', Rule::in(\Larafire\Services\TrustedProxies::HEADERS)],
            'proxies.list' => ['nullable', 'string', 'max:5000', function (string $attribute, mixed $value, \Closure $fail): void {
                foreach (preg_split('/[\s,]+/', (string) $value) ?: [] as $item) {
                    if (trim($item) !== '' && ! \Larafire\Support\Security\IpRangeSet::isIpOrRange(trim($item))) {
                        $fail(larafire_t(':value is not an IP address or range.', ['value' => trim($item)]));

                        return;
                    }
                }
            }],
            'alerts' => ['nullable', 'array'],
            'alerts.min_level' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'alerts.throttle_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'alerts.max_per_hour' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'alerts.delivery' => ['nullable', Rule::in(\Larafire\Services\AlertDispatcher::DELIVERY)],
            'alerts.events' => ['nullable', 'array'],
            'alerts.events.*' => ['nullable', 'boolean'],
            'alerts.channels' => ['nullable', 'array'],
            'alerts.channels.*.enabled' => ['nullable', 'boolean'],
            'alerts.channels.*.url' => ['nullable', 'string', 'max:1000', 'regex:~^https?://~i'],
            'alerts.channels.*.token' => ['nullable', 'string', 'max:200'],
            'alerts.channels.*.chat_id' => ['nullable', 'string', 'max:100'],
            'alerts.channels.*.secret' => ['nullable', 'string', 'max:200'],
            'country_mode' => ['nullable', Rule::in(['disabled', 'blocklist', 'allowlist'])],
            'country_block' => ['nullable', 'string', 'max:1000'],
            'country_allow' => ['nullable', 'string', 'max:1000'],
            'country_block_unknown' => ['nullable', 'boolean'],
            'vpn_block_vpn' => ['nullable', 'boolean'],
            'vpn_block_proxy' => ['nullable', 'boolean'],
            'vpn_block_hosting' => ['nullable', 'boolean'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['nullable', 'boolean'],
            'custom_channels' => ['nullable', 'string', 'max:500'],
            'unknown_channels' => ['nullable', Rule::in(['protect', 'skip'])],
            'report_schedule_enabled' => ['nullable', 'boolean'],
            'report_style' => ['nullable', Rule::in(\Larafire\Services\FirewallReportService::STYLES)],
            'report_frequency' => ['nullable', Rule::in(['daily', 'weekly'])],
            'report_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'report_day_of_week' => ['nullable', 'integer', 'min:0', 'max:6'],
            'report_period_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'schedules' => ['nullable', 'array', 'max:'.\Larafire\Services\FirewallReportService::MAX_SCHEDULES],
            'schedules.*.id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'schedules.*.name' => ['nullable', 'string', 'max:60'],
            'schedules.*.enabled' => ['nullable', 'boolean'],
            'schedules.*.frequency' => ['required', Rule::in(['daily', 'weekly'])],
            'schedules.*.time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'schedules.*.day_of_week' => ['nullable', 'integer', 'min:0', 'max:6'],
            'schedules.*.period_days' => ['required', 'integer', 'min:1', 'max:90'],
            'schedules.*.format' => ['nullable', Rule::in(['html', 'pdf', 'both'])],
            'schedules.*.recipients' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Each schedule's own recipients must be real addresses.
     */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Validation\Validator $validator): void {
            foreach ((array) $this->input('schedules', []) as $i => $schedule) {
                $invalid = [];
                \Larafire\Services\FirewallReportService::parseEmails((string) ($schedule['recipients'] ?? ''), $invalid);

                if ($invalid !== []) {
                    $validator->errors()->add("schedules.{$i}.recipients", larafire_t('Not a valid email address: :emails', ['emails' => implode(', ', $invalid)]));
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'enabled.required' => larafire_t('Firewall enabled state is required.'),
            'profile.in' => larafire_t('Choose Basic, Standard, Advanced or Custom protection.'),
            'country_mode.in' => larafire_t('Country mode must be disabled, blocklist, or allowlist.'),
            'smtp_host.required_if' => larafire_t('Enter the SMTP host to send with LaraFire SMTP.'),
            'smtp_from_address.required_if' => larafire_t('Enter the sender address to send with LaraFire SMTP.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'profile' => strtolower((string) $this->input('profile', ProtectionProfiles::DEFAULT)),
            'enabled' => $this->boolean('enabled'),
            'traffic_track' => $this->boolean('traffic_track'),
            'launcher' => $this->boolean('launcher'),
            'theme' => $this->boolean('theme'),
            'notify_mail' => $this->boolean('notify_mail'),
            'country_block_unknown' => $this->boolean('country_block_unknown'),
            'vpn_block_vpn' => $this->boolean('vpn_block_vpn'),
            'vpn_block_proxy' => $this->boolean('vpn_block_proxy'),
            'vpn_block_hosting' => $this->boolean('vpn_block_hosting'),
            'report_schedule_enabled' => $this->boolean('report_schedule_enabled'),
        ]);

        // Checkboxes: a schedule's "enabled" switch sends 0/1 through a hidden field.
        // A form sends lf_schedules_present even with every schedule removed; older forms send neither.
        if ($this->has('schedules') || $this->has('lf_schedules_present')) {
            $schedules = [];
            foreach ((array) $this->input('schedules', []) as $schedule) {
                if (is_array($schedule)) {
                    $schedule['enabled'] = filter_var($schedule['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
                    $schedules[] = $schedule;
                }
            }
            $this->merge(['schedules' => $schedules]);
        }

        $channels = [];

        foreach ((array) $this->input('channels', []) as $name => $value) {
            $key = strtolower(trim((string) $name));

            if ($key === '' || ! preg_match('/^[a-z][a-z0-9_-]*$/', $key)) {
                continue;
            }

            $channels[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        foreach (preg_split('/[\s,;]+/', (string) $this->input('custom_channels', '')) ?: [] as $name) {
            $key = strtolower(trim($name));

            if ($key === '' || ! preg_match('/^[a-z][a-z0-9_-]*$/', $key)) {
                continue;
            }

            $channels[$key] = $channels[$key] ?? true;
        }

        if ($channels !== []) {
            $this->merge(['channels' => $channels]);
        }
    }
}
