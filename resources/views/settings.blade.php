@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ __('firewall::menu.firewall_settings') }}</span>
@endsection

@section('content')
<x-page-header
    title="Firewall Settings"
    subtitle="Master switch, geo/VPN restrictions, notifications, and per-rule toggles"
    icon="ph ph-gear" />

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<form action="{{ route('admin.firewall.settings.update') }}" method="POST">
    @csrf

    <x-form-section title="WAF master & channels" :icon="larafire_icon('ph-shield-checkered')">
        <div class="form-check form-switch mb-3">
            <input type="hidden" name="enabled" value="0">
            <input type="checkbox" class="form-check-input" name="enabled" id="firewall_enabled" value="1"
                {{ $enabled ? 'checked' : '' }}>
            <label class="form-check-label fw-semibold" for="firewall_enabled">Enable Web Application Firewall</label>
        </div>
        <div class="form-text mb-3">When disabled, all firewall middleware is skipped.</div>

        <div class="fw-semibold fs-sm mb-2">Apply to channels</div>
        <div class="{{ larafire_grid() }}">
            @php
                $channelMeta = [
                    'web' => ['icon' => 'ph-desktop', 'hint' => 'Browser / Blade / Inertia sessions'],
                    'mobile' => ['icon' => 'ph-device-mobile', 'hint' => 'Apps sending X-Client-Channel: mobile'],
                    'api' => ['icon' => 'ph-plugs-connected', 'hint' => 'JSON / third-party API clients'],
                ];
                $ordered = array_unique(array_merge(['web', 'mobile', 'api'], array_keys($channels)));
            @endphp
            @foreach ($ordered as $channelName)
                <div class="{{ larafire_col(4) }}">
                    <div class="border rounded p-3 h-100">
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="channels[{{ $channelName }}]" value="0">
                            <input type="checkbox" class="form-check-input" name="channels[{{ $channelName }}]" id="channel_{{ $channelName }}" value="1"
                                {{ ($channels[$channelName] ?? true) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="channel_{{ $channelName }}">
                                <i class="{{ larafire_icon($channelMeta[$channelName]['icon'] ?? 'ph-broadcast') }} me-1"></i>
                                {{ strtoupper($channelName) === $channelName ? $channelName : ucfirst($channelName) }}
                            </label>
                        </div>
                        <div class="fs-xs text-muted mt-1">
                            {{ $channelMeta[$channelName]['hint'] ?? ('Custom channel via X-Client-Channel: '.$channelName) }}
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-3">
            <label class="form-label fs-sm fw-semibold" for="custom_channels">Add custom channels</label>
            <input type="text" class="form-control form-control-sm" name="custom_channels" id="custom_channels"
                value="{{ old('custom_channels', implode(', ', $customChannelNames ?? [])) }}"
                placeholder="admin, pos, kiosk">
            <div class="form-text">Comma-separated. Not limited to web/mobile/api — any name works with <code>X-Client-Channel</code>.</div>
        </div>

        <div class="mt-3">
            <label class="form-label fs-sm fw-semibold" for="unknown_channels">Unlisted channels</label>
            <select class="form-select form-select-sm" name="unknown_channels" id="unknown_channels">
                <option value="protect" @selected(($unknownChannels ?? 'protect') === 'protect')>Protect (scan new channels)</option>
                <option value="skip" @selected(($unknownChannels ?? 'protect') === 'skip')>Skip (bypass WAF if not in list)</option>
            </select>
        </div>

        <div class="form-text mt-2">
            Middleware groups come from <code>FIREWALL_MIDDLEWARE_GROUPS</code> (default <code>web,mobile,api</code>).
            Blocked SPA/API/mobile requests receive JSON <code>{"error":"firewall_blocked"}</code>.
        </div>
    </x-form-section>

    @include('firewall::settings._profile')

    <div class="{{ larafire_grid() }}">
        <div class="{{ larafire_col(6) }}">
            <x-form-section title="Country restriction" :icon="larafire_icon('ph-globe-hemisphere-west')">
                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="middleware[country][enabled]" value="0">
                    <input type="checkbox" class="form-check-input"
                        name="middleware[country][enabled]"
                        id="mw_country" value="1"
                        {{ ($middleware['country']['enabled'] ?? false) ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold" for="mw_country">Enable country filter</label>
                </div>

                {!! \Larafire\Support\Form::label('country_mode', 'Mode', ['class' => 'form-label fs-sm']) !!}
                {!! \Larafire\Support\Form::select('country_mode', [
                    'disabled' => 'Disabled (ignore lists)',
                    'blocklist' => 'Blocklist — block listed countries',
                    'allowlist' => 'Allowlist — allow only listed countries',
                ], old('country_mode', $countryMode), ['class' => 'form-control form-control-sm mb-3']) !!}

                {!! \Larafire\Support\Form::label('country_block', 'Block countries (ISO codes)', ['class' => 'form-label fs-sm']) !!}
                {!! \Larafire\Support\Form::text('country_block', old('country_block', $countryBlock), [
                    'class' => 'form-control form-control-sm',
                    'placeholder' => 'CN, RU, KP',
                ]) !!}
                <div class="form-text mb-3">Comma-separated ISO 3166-1 alpha-2 codes used in blocklist mode.</div>

                {!! \Larafire\Support\Form::label('country_allow', 'Allow countries (ISO codes)', ['class' => 'form-label fs-sm']) !!}
                {!! \Larafire\Support\Form::text('country_allow', old('country_allow', $countryAllow), [
                    'class' => 'form-control form-control-sm',
                    'placeholder' => 'BD, US, GB',
                ]) !!}
                <div class="form-text mb-3">Comma-separated codes used in allowlist mode. You can also add ISO codes as Rules (group: country).</div>

                <div class="form-check form-switch">
                    <input type="hidden" name="country_block_unknown" value="0">
                    <input type="checkbox" class="form-check-input" name="country_block_unknown" id="country_block_unknown" value="1"
                        {{ old('country_block_unknown', $countryBlockUnknown) ? 'checked' : '' }}>
                    <label class="form-check-label" for="country_block_unknown">Block unknown / unresolved countries</label>
                </div>
            </x-form-section>
        </div>

        <div class="{{ larafire_col(6) }}">
            <x-form-section title="VPN / proxy restriction" :icon="larafire_icon('ph-shield-warning')">
                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="middleware[vpn][enabled]" value="0">
                    <input type="checkbox" class="form-check-input"
                        name="middleware[vpn][enabled]"
                        id="mw_vpn" value="1"
                        {{ ($middleware['vpn']['enabled'] ?? false) ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold" for="mw_vpn">Enable VPN / proxy filter</label>
                </div>

                <div class="form-check form-switch mb-2">
                    <input type="hidden" name="vpn_block_vpn" value="0">
                    <input type="checkbox" class="form-check-input" name="vpn_block_vpn" id="vpn_block_vpn" value="1"
                        {{ old('vpn_block_vpn', $vpnBlockVpn) ? 'checked' : '' }}>
                    <label class="form-check-label" for="vpn_block_vpn">Block known VPN exits</label>
                </div>

                <div class="form-check form-switch mb-2">
                    <input type="hidden" name="vpn_block_proxy" value="0">
                    <input type="checkbox" class="form-check-input" name="vpn_block_proxy" id="vpn_block_proxy" value="1"
                        {{ old('vpn_block_proxy', $vpnBlockProxy) ? 'checked' : '' }}>
                    <label class="form-check-label" for="vpn_block_proxy">Block open proxies / anonymizers</label>
                </div>

                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="vpn_block_hosting" value="0">
                    <input type="checkbox" class="form-check-input" name="vpn_block_hosting" id="vpn_block_hosting" value="1"
                        {{ old('vpn_block_hosting', $vpnBlockHosting) ? 'checked' : '' }}>
                    <label class="form-check-label" for="vpn_block_hosting">Block hosting / datacenter IPs</label>
                </div>

                <div class="form-text">
                    Uses Cloudflare country headers when present, then ip-api.com, then optional IPinfo
                    (<code>FIREWALL_IPINFO_TOKEN</code>). Results are cached for
                    {{ (int) config('firewall.geo.cache_hours', 12) }} hours.
                </div>
            </x-form-section>
        </div>

        <div class="{{ larafire_col(6) }}">
            <x-form-section title="Email notifications" :icon="larafire_icon('ph-envelope-simple')">
                <div class="d-flex flex-wrap gap-1 mb-3">
                    <a href="{{ route('admin.firewall.report.show') }}" class="btn btn-sm btn-light border py-0">
                        <i class="{{ larafire_icon('ph-chart-bar') }} me-1"></i> View report
                    </a>
                    <a href="{{ route('admin.firewall.report.print') }}" target="_blank" class="btn btn-sm btn-light border py-0">
                        <i class="{{ larafire_icon('ph-printer') }} me-1"></i> Print
                    </a>
                    <button type="button"
                        class="btn btn-sm btn-primary py-0"
                        data-bs-toggle="modal"
                        data-bs-target="#firewall-send-report-modal">
                        <i class="{{ larafire_icon('ph-paper-plane-tilt') }} me-1"></i> Send now
                    </button>
                </div>
                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="notify_mail" value="0">
                    <input type="checkbox" class="form-check-input" name="notify_mail" id="notify_mail" value="1"
                        {{ $notifyMail ? 'checked' : '' }}>
                    <label class="form-check-label" for="notify_mail">Notify on attack</label>
                </div>
                {!! \Larafire\Support\Form::label('notify_mail_to', 'Recipients (comma-separated)', ['class' => 'form-label fs-sm']) !!}
                {!! \Larafire\Support\Form::text('notify_mail_to', old('notify_mail_to', $notifyMailTo), ['class' => 'form-control form-control-sm', 'placeholder' => 'security@example.com']) !!}
                <div class="form-text mb-3">Used for instant attack alerts and security reports.</div>

                <div class="border rounded p-3 bg-body-tertiary bg-opacity-50">
                    <div class="form-check form-switch mb-2">
                        <input type="hidden" name="report_schedule_enabled" value="0">
                        <input type="checkbox" class="form-check-input" name="report_schedule_enabled" id="report_schedule_enabled" value="1"
                            {{ old('report_schedule_enabled', $reportScheduleEnabled) ? 'checked' : '' }}
                            data-bs-toggle="collapse" data-bs-target="#firewall-report-schedule" aria-expanded="{{ old('report_schedule_enabled', $reportScheduleEnabled) ? 'true' : 'false' }}">
                        <label class="form-check-label fw-semibold" for="report_schedule_enabled">Schedule report auto-send</label>
                    </div>
                    <div class="fs-xs text-muted mb-2">Optional. Keep off to only send reports manually.</div>

                    <div class="collapse {{ old('report_schedule_enabled', $reportScheduleEnabled) ? 'show' : '' }}" id="firewall-report-schedule">
                        <div class="{{ larafire_grid() }}">
                            <div class="{{ larafire_col(6) }}">
                                {!! \Larafire\Support\Form::label('report_frequency', 'Frequency', ['class' => 'form-label fs-sm']) !!}
                                {!! \Larafire\Support\Form::select('report_frequency', [
                                    'daily' => 'Daily',
                                    'weekly' => 'Weekly',
                                ], old('report_frequency', $reportFrequency), ['class' => 'form-control form-control-sm', 'id' => 'report_frequency']) !!}
                            </div>
                            <div class="{{ larafire_col(6) }}">
                                {!! \Larafire\Support\Form::label('report_time', 'Send at', ['class' => 'form-label fs-sm']) !!}
                                <input type="time" name="report_time" id="report_time"
                                    value="{{ old('report_time', $reportTime) }}"
                                    class="form-control form-control-sm">
                            </div>
                            <div class="{{ larafire_col(6) }}" id="report_day_wrap">
                                {!! \Larafire\Support\Form::label('report_day_of_week', 'Weekday', ['class' => 'form-label fs-sm']) !!}
                                {!! \Larafire\Support\Form::select('report_day_of_week', [
                                    0 => 'Sunday',
                                    1 => 'Monday',
                                    2 => 'Tuesday',
                                    3 => 'Wednesday',
                                    4 => 'Thursday',
                                    5 => 'Friday',
                                    6 => 'Saturday',
                                ], old('report_day_of_week', $reportDayOfWeek), ['class' => 'form-control form-control-sm']) !!}
                            </div>
                            <div class="{{ larafire_col(6) }}">
                                {!! \Larafire\Support\Form::label('report_period_days', 'Report covers (days)', ['class' => 'form-label fs-sm']) !!}
                                {!! \Larafire\Support\Form::number('report_period_days', old('report_period_days', $reportPeriodDays), ['class' => 'form-control form-control-sm', 'min' => 1, 'max' => 90]) !!}
                            </div>
                        </div>
                        <div class="fs-xs text-muted mt-2">
                            Timezone: {{ $reportScheduleStatus['timezone'] ?? config('app.timezone') }}
                            @if (! empty($reportScheduleStatus['next_at']))
                                · Next auto-send: {{ $reportScheduleStatus['next_at'] }}
                                @if (! empty($reportScheduleStatus['reason']))
                                    ({{ $reportScheduleStatus['reason'] }})
                                @endif
                            @endif
                            @if (! empty($reportLastSentAt))
                                · Last sent: {{ \Illuminate\Support\Carbon::parse($reportLastSentAt)->diffForHumans() }}
                            @endif
                        </div>
                    </div>
                </div>
            </x-form-section>
        </div>

        <div class="{{ larafire_col(6) }}">
            @php
                $isPreset = \Larafire\Support\ProtectionProfiles::isPreset(old('profile', $profile));
            @endphp
            <x-form-section title="Detection rules" :icon="larafire_icon('ph-sliders-horizontal')">
                <div id="lf_rules_managed" class="alert alert-info py-2 fs-sm {{ $isPreset ? '' : 'd-none' }}">
                    <i class="{{ larafire_icon('ph-info') }} me-1"></i>
                    Managed by the <strong id="lf_rules_profile">{{ $profiles[old('profile', $profile)]['label'] ?? '' }}</strong> profile.
                    Choose <strong>Custom</strong> above to change individual rules.
                </div>
                <div class="{{ larafire_grid() }}">
                    @foreach ($middleware as $name => $rule)
                        @if (in_array($name, ['country', 'vpn'], true))
                            @continue
                        @endif
                    <div class="{{ larafire_col(6) }}">
                        <div class="form-check form-switch">
                            <input type="hidden" name="middleware[{{ $name }}][enabled]" value="0">
                            <input type="checkbox" class="form-check-input"
                                name="middleware[{{ $name }}][enabled]"
                                id="mw_{{ $name }}" value="1" data-rule-toggle="{{ $name }}"
                                {{ ($rule['enabled'] ?? false) ? 'checked' : '' }}
                                @disabled($isPreset)>
                            <label class="form-check-label" for="mw_{{ $name }}">
                                {{ $ruleLabels[$name] ?? strtoupper($name) }}
                            </label>
                        </div>
                    </div>
                    @endforeach
                </div>
                <div class="form-text mt-2">Country and VPN are configured in the cards above and apply in every profile. Patterns remain in <code>config/firewall.php</code>; in Custom, auto-block thresholds do too.</div>
            </x-form-section>
        </div>
    </div>

    <div class="d-flex justify-content-end mt-2">
        <x-primary-button class="px-5">
            <i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i> Save settings
        </x-primary-button>
    </div>
</form>

<div class="mt-4">
    @include('firewall::settings._updates')
</div>

@include('firewall::partials.send-report-modal', [
    'recipients' => $reportRecipients ?? [],
    'defaultDays' => $reportPeriodDays ?? null,
])
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const frequency = document.getElementById('report_frequency');
    const dayWrap = document.getElementById('report_day_wrap');
    const syncDay = () => {
        if (! frequency || ! dayWrap) {
            return;
        }
        dayWrap.classList.toggle('d-none', frequency.value !== 'weekly');
    };
    frequency?.addEventListener('change', syncDay);
    syncDay();

    // Protection profile: presets drive (and lock) the rule toggles; Custom restores saved choices.
    const presets = @json(collect($profiles)->map(fn ($p) => $p['rules'])->all());
    const labels = @json(collect($profiles)->map(fn ($p) => $p['label'])->all());
    const customRules = @json($customRules);
    const managedNote = document.getElementById('lf_rules_managed');
    const managedName = document.getElementById('lf_rules_profile');

    const applyProfile = (key) => {
        const preset = presets[key] || null;

        document.querySelectorAll('.lf-profile').forEach((card) => {
            card.classList.toggle('is-active', card.getAttribute('for') === 'profile_' + key);
        });
        document.querySelectorAll('.lf-matrix [data-profile-col]').forEach((cell) => {
            cell.classList.toggle('is-active', cell.dataset.profileCol === key);
        });

        document.querySelectorAll('[data-rule-toggle]').forEach((input) => {
            const rule = input.dataset.ruleToggle;
            if (preset) {
                input.checked = !! preset[rule];
                input.disabled = true;
            } else {
                input.checked = !! customRules[rule];
                input.disabled = false;
            }
        });

        managedNote?.classList.toggle('d-none', ! preset);
        if (managedName) {
            managedName.textContent = labels[key] || '';
        }
    };

    document.querySelectorAll('input[name="profile"]').forEach((radio) => {
        radio.addEventListener('change', () => radio.checked && applyProfile(radio.value));
    });
    const current = document.querySelector('input[name="profile"]:checked');
    if (current) {
        applyProfile(current.value);
    }
});
</script>
@endpush