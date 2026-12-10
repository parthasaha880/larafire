@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ __('firewall::menu.firewall_settings') }}</span>
@endsection

@section('content')
<div class="card">
    <div class="card-header d-flex align-items-center gap-2 py-2">
        <div class="bg-primary bg-opacity-10 text-primary rounded d-flex align-items-center justify-content-center flex-shrink-0" style="width:32px;height:32px;">
            <i class="ph-gear"></i>
        </div>
        <div>
            <div class="fw-bold">Firewall Settings</div>
            <div class="text-muted fs-xs">Master switch, geo/VPN restrictions, notifications, and per-rule toggles</div>
        </div>
    </div>
    <div class="card-body p-4">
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

            <div class="row g-3">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body py-3">
                            <div class="form-check form-switch mb-3">
                                <input type="hidden" name="enabled" value="0">
                                <input type="checkbox" class="form-check-input" name="enabled" id="firewall_enabled" value="1"
                                    {{ $enabled ? 'checked' : '' }}>
                                <label class="form-check-label fw-semibold" for="firewall_enabled">Enable Web Application Firewall</label>
                            </div>
                            <div class="form-text mb-3">When disabled, all firewall middleware is skipped.</div>

                            <div class="fw-semibold fs-sm mb-2">Apply to channels</div>
                            <div class="row g-2">
                                @php
                                    $channelMeta = [
                                        'web' => ['icon' => 'ph-desktop text-primary', 'hint' => 'Browser / Blade / Inertia sessions'],
                                        'mobile' => ['icon' => 'ph-device-mobile text-info', 'hint' => 'Apps sending X-Client-Channel: mobile'],
                                        'api' => ['icon' => 'ph-plugs-connected text-dark', 'hint' => 'JSON / third-party API clients'],
                                    ];
                                    $ordered = array_unique(array_merge(['web', 'mobile', 'api'], array_keys($channels)));
                                @endphp
                                @foreach ($ordered as $channelName)
                                    <div class="col-md-4">
                                        <div class="border rounded-3 p-3 h-100">
                                            <div class="form-check form-switch mb-0">
                                                <input type="hidden" name="channels[{{ $channelName }}]" value="0">
                                                <input type="checkbox" class="form-check-input" name="channels[{{ $channelName }}]" id="channel_{{ $channelName }}" value="1"
                                                    {{ ($channels[$channelName] ?? true) ? 'checked' : '' }}>
                                                <label class="form-check-label fw-semibold" for="channel_{{ $channelName }}">
                                                    <i class="{{ $channelMeta[$channelName]['icon'] ?? 'ph-broadcast me-0 text-secondary' }} me-1"></i>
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
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-header py-2 bg-body-tertiary d-flex align-items-center gap-2">
                            <i class="ph-globe-hemisphere-west text-primary"></i>
                            <span class="fw-bold fs-sm">Country restriction</span>
                        </div>
                        <div class="card-body">
                            <div class="form-check form-switch mb-3">
                                <input type="hidden" name="middleware[country][enabled]" value="0">
                                <input type="checkbox" class="form-check-input"
                                    name="middleware[country][enabled]"
                                    id="mw_country" value="1"
                                    {{ ($middleware['country']['enabled'] ?? false) ? 'checked' : '' }}>
                                <label class="form-check-label fw-semibold" for="mw_country">Enable country filter</label>
                            </div>

                            {!! Form::label('country_mode', 'Mode', ['class' => 'form-label fs-sm']) !!}
                            {!! Form::select('country_mode', [
                                'disabled' => 'Disabled (ignore lists)',
                                'blocklist' => 'Blocklist — block listed countries',
                                'allowlist' => 'Allowlist — allow only listed countries',
                            ], old('country_mode', $countryMode), ['class' => 'form-control form-control-sm mb-3']) !!}

                            {!! Form::label('country_block', 'Block countries (ISO codes)', ['class' => 'form-label fs-sm']) !!}
                            {!! Form::text('country_block', old('country_block', $countryBlock), [
                                'class' => 'form-control form-control-sm',
                                'placeholder' => 'CN, RU, KP',
                            ]) !!}
                            <div class="form-text mb-3">Comma-separated ISO 3166-1 alpha-2 codes used in blocklist mode.</div>

                            {!! Form::label('country_allow', 'Allow countries (ISO codes)', ['class' => 'form-label fs-sm']) !!}
                            {!! Form::text('country_allow', old('country_allow', $countryAllow), [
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
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-header py-2 bg-body-tertiary d-flex align-items-center gap-2">
                            <i class="ph-shield-warning text-warning"></i>
                            <span class="fw-bold fs-sm">VPN / proxy restriction</span>
                        </div>
                        <div class="card-body">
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
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header py-2 bg-body-tertiary d-flex align-items-center justify-content-between gap-2">
                            <span class="fw-bold fs-sm">Email notifications</span>
                            <div class="d-flex flex-wrap gap-1">
                                <a href="{{ route('admin.firewall.report.show') }}" class="btn btn-sm btn-light border py-0">
                                    <i class="ph-chart-bar me-1"></i> View report
                                </a>
                                <a href="{{ route('admin.firewall.report.print') }}" target="_blank" class="btn btn-sm btn-light border py-0">
                                    <i class="ph-printer me-1"></i> Print
                                </a>
                                <button type="button"
                                    class="btn btn-sm btn-primary py-0"
                                    data-bs-toggle="modal"
                                    data-bs-target="#firewall-send-report-modal">
                                    <i class="ph-paper-plane-tilt me-1"></i> Send now
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="form-check form-switch mb-3">
                                <input type="hidden" name="notify_mail" value="0">
                                <input type="checkbox" class="form-check-input" name="notify_mail" id="notify_mail" value="1"
                                    {{ $notifyMail ? 'checked' : '' }}>
                                <label class="form-check-label" for="notify_mail">Notify on attack</label>
                            </div>
                            {!! Form::label('notify_mail_to', 'Recipients (comma-separated)', ['class' => 'form-label fs-sm']) !!}
                            {!! Form::text('notify_mail_to', old('notify_mail_to', $notifyMailTo), ['class' => 'form-control form-control-sm', 'placeholder' => 'security@example.com']) !!}
                            <div class="form-text mb-3">Used for instant attack alerts and security reports.</div>

                            <div class="border rounded-3 p-3 bg-body-tertiary bg-opacity-50">
                                <div class="form-check form-switch mb-2">
                                    <input type="hidden" name="report_schedule_enabled" value="0">
                                    <input type="checkbox" class="form-check-input" name="report_schedule_enabled" id="report_schedule_enabled" value="1"
                                        {{ old('report_schedule_enabled', $reportScheduleEnabled) ? 'checked' : '' }}
                                        data-bs-toggle="collapse" data-bs-target="#firewall-report-schedule" aria-expanded="{{ old('report_schedule_enabled', $reportScheduleEnabled) ? 'true' : 'false' }}">
                                    <label class="form-check-label fw-semibold" for="report_schedule_enabled">Schedule report auto-send</label>
                                </div>
                                <div class="fs-xs text-muted mb-2">Optional. Keep off to only send reports manually.</div>

                                <div class="collapse {{ old('report_schedule_enabled', $reportScheduleEnabled) ? 'show' : '' }}" id="firewall-report-schedule">
                                    <div class="row g-2">
                                        <div class="col-sm-6">
                                            {!! Form::label('report_frequency', 'Frequency', ['class' => 'form-label fs-sm']) !!}
                                            {!! Form::select('report_frequency', [
                                                'daily' => 'Daily',
                                                'weekly' => 'Weekly',
                                            ], old('report_frequency', $reportFrequency), ['class' => 'form-control form-control-sm', 'id' => 'report_frequency']) !!}
                                        </div>
                                        <div class="col-sm-6">
                                            {!! Form::label('report_time', 'Send at', ['class' => 'form-label fs-sm']) !!}
                                            <input type="time" name="report_time" id="report_time"
                                                value="{{ old('report_time', $reportTime) }}"
                                                class="form-control form-control-sm">
                                        </div>
                                        <div class="col-sm-6" id="report_day_wrap">
                                            {!! Form::label('report_day_of_week', 'Weekday', ['class' => 'form-label fs-sm']) !!}
                                            {!! Form::select('report_day_of_week', [
                                                0 => 'Sunday',
                                                1 => 'Monday',
                                                2 => 'Tuesday',
                                                3 => 'Wednesday',
                                                4 => 'Thursday',
                                                5 => 'Friday',
                                                6 => 'Saturday',
                                            ], old('report_day_of_week', $reportDayOfWeek), ['class' => 'form-control form-control-sm']) !!}
                                        </div>
                                        <div class="col-sm-6">
                                            {!! Form::label('report_period_days', 'Report covers (days)', ['class' => 'form-label fs-sm']) !!}
                                            {!! Form::number('report_period_days', old('report_period_days', $reportPeriodDays), ['class' => 'form-control form-control-sm', 'min' => 1, 'max' => 90]) !!}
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
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header py-2 bg-body-tertiary">
                            <span class="fw-bold fs-sm">Detection rules</span>
                        </div>
                        <div class="card-body">
                            <div class="row g-2">
                                @foreach ($middleware as $name => $rule)
                                    @if (in_array($name, ['country', 'vpn'], true))
                                        @continue
                                    @endif
                                <div class="col-12 col-xl-6">
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="middleware[{{ $name }}][enabled]" value="0">
                                        <input type="checkbox" class="form-check-input"
                                            name="middleware[{{ $name }}][enabled]"
                                            id="mw_{{ $name }}" value="1"
                                            {{ ($rule['enabled'] ?? false) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="mw_{{ $name }}">
                                            {{ $ruleLabels[$name] ?? strtoupper($name) }}
                                        </label>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                            <div class="form-text mt-2">Country and VPN are configured in the cards above. Pattern thresholds remain in <code>config/firewall.php</code> / env.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end mt-4">
                <x-primary-button class="px-5">
                    <i class="ph-floppy-disk me-1"></i> Save settings
                </x-primary-button>
            </div>
        </form>

        @include('firewall::partials.send-report-modal', [
            'recipients' => $reportRecipients ?? [],
            'defaultDays' => $reportPeriodDays ?? null,
        ])
    </div>
</div>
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
});
</script>
@endpush
