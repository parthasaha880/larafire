@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ larafire_t('Settings') }}</span>
@endsection

@section('content')
<x-page-header
    :title="larafire_t('Firewall Settings')"
    :subtitle="larafire_t('Master switch, geo/VPN restrictions, notifications, and per-rule toggles')"
    icon="ph ph-gear" />

@if (\Larafire\Support\Tenancy::current() !== null)
    <div class="alert alert-info small">{{ larafire_t('These settings are shared by every tenant. You can view them here; the central admin changes them.') }}</div>
@endif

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

<form action="{{ route('admin.firewall.settings.update') }}" method="POST" id="lf-settings-form" data-after="{{ route('admin.firewall.settings.index') }}">
    @csrf

    <x-form-section :title="larafire_t('Language')" :icon="larafire_icon('ph-translate')">
        <div class="{{ larafire_grid() }}">
            <div class="{{ larafire_col(6) }}">
                <label for="locale" class="form-label fw-semibold fs-sm">{{ larafire_t('LaraFire language') }}</label>
                <select name="locale" id="locale" class="form-control form-control-sm select">
                    <option value="auto" @selected(old('locale', $localeSetting) === 'auto')>{{ larafire_t('Same as the application (:locale)', ['locale' => app()->getLocale()]) }}</option>
                    @foreach (\Larafire\Support\Languages::options() as $code => $label)
                        <option value="{{ $code }}" @selected(old('locale', $localeSetting) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="form-text">{{ larafire_t('Language of the LaraFire pages, reports and emails. Arabic and Urdu use a right-to-left layout.') }}</div>
            </div>
        </div>
    </x-form-section>

    <x-form-section :title="larafire_t('Appearance')" :icon="larafire_icon('ph-palette')">
        @if ($themeLayoutOwn && $themeAvailable)
            <div class="form-check form-switch mb-1">
                <input type="hidden" name="theme" value="0">
                <input type="checkbox" class="form-check-input" name="theme" id="firewall_theme" value="1"
                    {{ $themeWanted ? 'checked' : '' }}>
                <label class="form-check-label fw-semibold" for="firewall_theme">{{ larafire_t('Use the app\'s colours and font') }}</label>
            </div>
            <div class="form-text">{{ larafire_t('LaraFire pages take the colours, corners, font and light or dark mode from your app\'s theme (resources/css/app.css). Turn off for LaraFire\'s own look.') }}</div>
        @elseif ($themeLayoutOwn)
            <div class="form-text">{{ larafire_t('No theme colours were found in resources/css/app.css, so LaraFire uses its own look.') }}</div>
        @else
            <div class="form-text">{{ larafire_t('LaraFire pages already use your app\'s layout.') }}</div>
        @endif
    </x-form-section>

    <x-form-section :title="larafire_t('Admin shortcut')" :icon="larafire_icon('ph-compass')">
        <div class="form-check form-switch mb-1">
            <input type="hidden" name="launcher" value="0">
            <input type="checkbox" class="form-check-input" name="launcher" id="firewall_launcher" value="1"
                {{ $launcherEnabled ? 'checked' : '' }}>
            <label class="form-check-label fw-semibold" for="firewall_launcher">{{ larafire_t('Show a Firewall button on the app\'s pages') }}</label>
        </div>
        <div class="form-text mb-3">
            {{ larafire_t('A small button in the corner of your own pages opens the LaraFire pages. Only signed-in users with Firewall access see it. Useful when your menu has no Firewall entry.') }}
            @if ($launcherHostMenu)
                {{ larafire_t('Your app\'s menu already lists Firewall, so it is off by default.') }}
            @endif
        </div>
        <div class="{{ larafire_grid() }}">
            <div class="{{ larafire_col(6) }}">
                <label for="launcher_position" class="form-label fw-semibold fs-sm">{{ larafire_t('Button position') }}</label>
                <select name="launcher_position" id="launcher_position" class="form-control form-control-sm select">
                    <option value="bottom-right" @selected(old('launcher_position', $launcherPosition) === 'bottom-right')>{{ larafire_t('Bottom right') }}</option>
                    <option value="bottom-left" @selected(old('launcher_position', $launcherPosition) === 'bottom-left')>{{ larafire_t('Bottom left') }}</option>
                </select>
                <div class="form-text">{{ larafire_t('To list Firewall in your own sidebar instead, run php artisan larafire:menu.') }}</div>
            </div>
        </div>
    </x-form-section>

    <x-form-section :title="larafire_t('WAF master & channels')" :icon="larafire_icon('ph-shield-checkered')">
        <div class="form-check form-switch mb-3">
            <input type="hidden" name="enabled" value="0">
            <input type="checkbox" class="form-check-input" name="enabled" id="firewall_enabled" value="1"
                {{ $enabled ? 'checked' : '' }}>
            <label class="form-check-label fw-semibold" for="firewall_enabled">{{ larafire_t('Enable Web Application Firewall') }}</label>
        </div>
        <div class="form-text mb-3">{{ larafire_t('When disabled, all firewall middleware is skipped.') }}</div>

        <div class="form-check form-switch mb-1">
            <input type="hidden" name="traffic_track" value="0">
            <input type="checkbox" class="form-check-input" name="traffic_track" id="firewall_traffic_track" value="1"
                {{ $trafficTrack ? 'checked' : '' }}>
            <label class="form-check-label fw-semibold" for="firewall_traffic_track">{{ larafire_t('Count requests and visitors') }}</label>
        </div>
        <div class="form-text mb-3">{{ larafire_t('Shows today\'s requests and visitors on the dashboard. Turn off to skip the cache writes on every request.') }}</div>

        <div class="fw-semibold fs-sm mb-2">{{ larafire_t('Apply to channels') }}</div>
        <div class="{{ larafire_grid() }}">
            @php
                $channelMeta = [
                    'web' => ['icon' => 'ph-desktop', 'hint' => larafire_t('Browser / Blade / Inertia sessions')],
                    'mobile' => ['icon' => 'ph-device-mobile', 'hint' => larafire_t('Apps sending X-Client-Channel: mobile')],
                    'api' => ['icon' => 'ph-plugs-connected', 'hint' => larafire_t('JSON / third-party API clients')],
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
                                {{ larafire_t($channelName === 'api' ? 'API' : (strtoupper($channelName) === $channelName ? $channelName : ucfirst($channelName))) }}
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
            <label class="form-label fs-sm fw-semibold" for="custom_channels">{{ larafire_t('Add custom channels') }}</label>
            <input type="text" class="form-control form-control-sm" name="custom_channels" id="custom_channels"
                value="{{ old('custom_channels', implode(', ', $customChannelNames ?? [])) }}"
                placeholder="{{ larafire_t('admin, pos, kiosk') }}">
            <div class="form-text">{!! larafire_t('Comma-separated. Not limited to web/mobile/api — any name works with <code>X-Client-Channel</code>.') !!}</div>
        </div>

        <div class="mt-3">
            <label class="form-label fs-sm fw-semibold" for="unknown_channels">{{ larafire_t('Unlisted channels') }}</label>
            <select class="form-select form-select-sm" name="unknown_channels" id="unknown_channels">
                <option value="protect" @selected(($unknownChannels ?? 'protect') === 'protect')>{{ larafire_t('Protect (scan new channels)') }}</option>
                <option value="skip" @selected(($unknownChannels ?? 'protect') === 'skip')>{{ larafire_t('Skip (bypass WAF if not in list)') }}</option>
            </select>
        </div>

        <div class="form-text mt-2">
            {!! larafire_t('Middleware groups come from <code>FIREWALL_MIDDLEWARE_GROUPS</code> (default <code>web,mobile,api</code>). Blocked SPA/API/mobile requests receive JSON <code>{"error":"firewall_blocked"}</code>.') !!}
        </div>
    </x-form-section>

    @include('firewall::settings._profile')

    <div class="{{ larafire_grid() }}">
        <div class="{{ larafire_col(6) }}">
            <x-form-section :title="larafire_t('Country restriction')" :icon="larafire_icon('ph-globe-hemisphere-west')">
                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="middleware[country][enabled]" value="0">
                    <input type="checkbox" class="form-check-input"
                        name="middleware[country][enabled]"
                        id="mw_country" value="1"
                        {{ ($middleware['country']['enabled'] ?? false) ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold" for="mw_country">{{ larafire_t('Enable country filter') }}</label>
                </div>

                {!! \Larafire\Support\Form::label('country_mode', larafire_t('Mode'), ['class' => 'form-label fs-sm']) !!}
                {!! \Larafire\Support\Form::select('country_mode', [
                    'disabled' => larafire_t('Disabled (ignore lists)'),
                    'blocklist' => larafire_t('Blocklist — block listed countries'),
                    'allowlist' => larafire_t('Allowlist — allow only listed countries'),
                ], old('country_mode', $countryMode), ['class' => 'form-control form-control-sm mb-3']) !!}

                {!! \Larafire\Support\Form::label('country_block', larafire_t('Block countries (ISO codes)'), ['class' => 'form-label fs-sm']) !!}
                <div class="d-flex gap-2">
                    {!! \Larafire\Support\Form::text('country_block', old('country_block', $countryBlock), [
                        'class' => 'form-control form-control-sm',
                        'placeholder' => larafire_t('CN, RU, KP'),
                        'list' => 'lf-countries-country_block',
                        'autocomplete' => 'off',
                        'data-lf-country-input' => '1',
                    ]) !!}
                    <datalist id="lf-countries-country_block"></datalist>
                    <button type="button" class="btn btn-sm btn-light border flex-shrink-0 text-nowrap"
                        data-bs-toggle="modal" data-bs-target="#lf-country-modal"
                        data-lf-country-for="country_block" data-lf-country-title="{{ larafire_t('Block countries (ISO codes)') }}">
                        <i class="{{ larafire_icon('ph-list-checks') }} me-1"></i>{{ larafire_t('Select') }}
                    </button>
                </div>
                <div class="form-text mb-3">{{ larafire_t('Comma-separated ISO 3166-1 alpha-2 codes used in blocklist mode.') }}</div>

                {!! \Larafire\Support\Form::label('country_allow', larafire_t('Allow countries (ISO codes)'), ['class' => 'form-label fs-sm']) !!}
                <div class="d-flex gap-2">
                    {!! \Larafire\Support\Form::text('country_allow', old('country_allow', $countryAllow), [
                        'class' => 'form-control form-control-sm',
                        'placeholder' => larafire_t('BD, US, GB'),
                        'list' => 'lf-countries-country_allow',
                        'autocomplete' => 'off',
                        'data-lf-country-input' => '1',
                    ]) !!}
                    <datalist id="lf-countries-country_allow"></datalist>
                    <button type="button" class="btn btn-sm btn-light border flex-shrink-0 text-nowrap"
                        data-bs-toggle="modal" data-bs-target="#lf-country-modal"
                        data-lf-country-for="country_allow" data-lf-country-title="{{ larafire_t('Allow countries (ISO codes)') }}">
                        <i class="{{ larafire_icon('ph-list-checks') }} me-1"></i>{{ larafire_t('Select') }}
                    </button>
                </div>
                <div class="form-text mb-3">{{ larafire_t('Comma-separated codes used in allowlist mode. You can also add ISO codes as Rules (group: country).') }}</div>

                <div class="form-check form-switch">
                    <input type="hidden" name="country_block_unknown" value="0">
                    <input type="checkbox" class="form-check-input" name="country_block_unknown" id="country_block_unknown" value="1"
                        {{ old('country_block_unknown', $countryBlockUnknown) ? 'checked' : '' }}>
                    <label class="form-check-label" for="country_block_unknown">{{ larafire_t('Block unknown / unresolved countries') }}</label>
                </div>
            </x-form-section>
        </div>

        <div class="{{ larafire_col(6) }}">
            <x-form-section :title="larafire_t('VPN / proxy restriction')" :icon="larafire_icon('ph-shield-warning')">
                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="middleware[vpn][enabled]" value="0">
                    <input type="checkbox" class="form-check-input"
                        name="middleware[vpn][enabled]"
                        id="mw_vpn" value="1"
                        {{ ($middleware['vpn']['enabled'] ?? false) ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold" for="mw_vpn">{{ larafire_t('Enable VPN / proxy filter') }}</label>
                </div>

                <div class="form-check form-switch mb-2">
                    <input type="hidden" name="vpn_block_vpn" value="0">
                    <input type="checkbox" class="form-check-input" name="vpn_block_vpn" id="vpn_block_vpn" value="1"
                        {{ old('vpn_block_vpn', $vpnBlockVpn) ? 'checked' : '' }}>
                    <label class="form-check-label" for="vpn_block_vpn">{{ larafire_t('Block known VPN exits') }}</label>
                </div>

                <div class="form-check form-switch mb-2">
                    <input type="hidden" name="vpn_block_proxy" value="0">
                    <input type="checkbox" class="form-check-input" name="vpn_block_proxy" id="vpn_block_proxy" value="1"
                        {{ old('vpn_block_proxy', $vpnBlockProxy) ? 'checked' : '' }}>
                    <label class="form-check-label" for="vpn_block_proxy">{{ larafire_t('Block open proxies / anonymizers') }}</label>
                </div>

                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="vpn_block_hosting" value="0">
                    <input type="checkbox" class="form-check-input" name="vpn_block_hosting" id="vpn_block_hosting" value="1"
                        {{ old('vpn_block_hosting', $vpnBlockHosting) ? 'checked' : '' }}>
                    <label class="form-check-label" for="vpn_block_hosting">{{ larafire_t('Block hosting / datacenter IPs') }}</label>
                </div>

                <div class="form-text">
                    {!! larafire_t('Uses Cloudflare country headers when present, then ip-api.com, then optional IPinfo (:token). Results are cached for :hours hours.', ['token' => '<code>FIREWALL_IPINFO_TOKEN</code>', 'hours' => (int) config('firewall.geo.cache_hours', 12)]) !!}
                </div>
            </x-form-section>
        </div>

        <div class="{{ larafire_col(6) }}">
            <x-form-section :title="larafire_t('Email notifications')" :icon="larafire_icon('ph-envelope-simple')">
                <div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
                    <a href="{{ route('admin.firewall.report.show') }}" class="btn btn-sm btn-light border py-0">
                        <i class="{{ larafire_icon('ph-chart-bar') }} me-1"></i> {{ larafire_t('View report') }}
                    </a>
                    <a href="{{ route('admin.firewall.report.print') }}" target="_blank" class="btn btn-sm btn-light border py-0">
                        <i class="{{ larafire_icon('ph-printer') }} me-1"></i> {{ larafire_t('Print') }}
                    </a>
                    <button type="button"
                        class="btn btn-sm btn-primary py-0"
                        data-bs-toggle="modal"
                        data-bs-target="#firewall-send-report-modal">
                        <i class="{{ larafire_icon('ph-paper-plane-tilt') }} me-1"></i> {{ larafire_t('Send now') }}
                    </button>
                </div>
                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="notify_mail" value="0">
                    <input type="checkbox" class="form-check-input" name="notify_mail" id="notify_mail" value="1"
                        {{ $notifyMail ? 'checked' : '' }}>
                    <label class="form-check-label" for="notify_mail">{{ larafire_t('Notify on attack') }}</label>
                </div>
                {!! \Larafire\Support\Form::label('notify_mail_to', larafire_t('Recipients (comma-separated)'), ['class' => 'form-label fs-sm']) !!}
                {!! \Larafire\Support\Form::text('notify_mail_to', old('notify_mail_to', $notifyMailTo), ['class' => 'form-control form-control-sm', 'placeholder' => larafire_t('security@example.com')]) !!}
                <div class="form-text mb-3">{{ larafire_t('Used for instant attack alerts and security reports.') }}</div>

                <div class="border rounded p-3 bg-body-tertiary bg-opacity-50">
                    <div class="form-check form-switch mb-2">
                        <input type="hidden" name="report_schedule_enabled" value="0">
                        <input type="checkbox" class="form-check-input" name="report_schedule_enabled" id="report_schedule_enabled" value="1"
                            {{ old('report_schedule_enabled', $reportScheduleEnabled) ? 'checked' : '' }}
                            data-bs-toggle="collapse" data-bs-target="#firewall-report-schedule" aria-expanded="{{ old('report_schedule_enabled', $reportScheduleEnabled) ? 'true' : 'false' }}">
                        <label class="form-check-label fw-semibold" for="report_schedule_enabled">{{ larafire_t('Schedule report auto-send') }}</label>
                    </div>
                    <div class="fs-xs text-muted mb-2">{{ larafire_t('Optional. Keep off to only send reports manually.') }}</div>

                    <div class="collapse {{ old('report_schedule_enabled', $reportScheduleEnabled) ? 'show' : '' }}" id="firewall-report-schedule">
                        @include('firewall::settings._report-schedules')

                        <div class="fs-xs text-muted mt-2">
                            {{ larafire_t('Timezone: :zone', ['zone' => $reportScheduleStatus['timezone'] ?? config('app.timezone')]) }}
                            @if (! empty($reportScheduleStatus['next_at']))
                                · {{ larafire_t('Next auto-send: :time', ['time' => $reportScheduleStatus['next_at']]) }}
                            @endif
                            @if (! empty($reportLastSentAt))
                                · {{ larafire_t('Last sent: :time', ['time' => \Illuminate\Support\Carbon::parse($reportLastSentAt)->diffForHumans()]) }}
                            @endif
                        </div>
                    </div>
                </div>

                @php
                    $mailSource = old('mail_source', $mailDelivery['source']);
                    $smtp = $mailDelivery['smtp'];
                    $mailLogsOnly = $mailer->canSend() && $mailer->onlyLogs();
                @endphp
                <div class="border rounded p-3 mt-3" id="lf_mail_delivery">
                    <label for="mail_source" class="form-label fw-semibold fs-sm">{{ larafire_t('Send emails with') }}</label>
                    <select name="mail_source" id="mail_source" class="form-control form-control-sm select">
                        <option value="auto" @selected($mailSource === 'auto')>{{ larafire_t('Automatic: the app\'s mail gateway, else its .env settings') }}</option>
                        <option value="env" @selected($mailSource === 'env')>{{ larafire_t('The app\'s .env mail settings (MAIL_*)') }}</option>
                        <option value="larafire" @selected($mailSource === 'larafire')>{{ larafire_t('LaraFire SMTP (set below)') }}</option>
                    </select>
                    <div class="form-text">
                        @if ($mailGateway)
                            {{ larafire_t('Your app has a mail gateway (:name). Automatic uses it.', ['name' => $mailGateway]) }}
                        @else
                            {{ larafire_t('Your app has no mail gateway, so Automatic uses the .env mail settings, whatever MAIL_MAILER is (log, smtp, …).') }}
                        @endif
                    </div>
                    <div class="fs-xs mt-2 {{ ! $mailer->canSend() ? 'text-danger' : ($mailLogsOnly ? 'text-warning-emphasis' : 'text-muted') }}">
                        <i class="{{ larafire_icon($mailer->canSend() && ! $mailLogsOnly ? 'ph-envelope-simple' : 'ph-warning') }} me-1"></i>{{ larafire_t('Saved choice sends with') }}: {{ $mailer->describe() }}
                        @if ($mailLogsOnly)
                            · {{ larafire_t('This mailer writes to the log; nobody receives the email.') }}
                        @endif
                    </div>

                    <div id="lf_smtp_fields" class="mt-3 {{ $mailSource === 'larafire' ? '' : 'd-none' }}">
                        <div class="{{ larafire_grid() }}">
                            <div class="{{ larafire_col(8) }} mb-2">
                                <label for="smtp_host" class="form-label fs-sm">{{ larafire_t('SMTP host') }}</label>
                                <input type="text" name="smtp_host" id="smtp_host" class="form-control form-control-sm @error('smtp_host') is-invalid @enderror" value="{{ old('smtp_host', $smtp['host']) }}" placeholder="smtp.example.com" autocomplete="off">
                                @error('smtp_host')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="{{ larafire_col(4) }} mb-2">
                                <label for="smtp_port" class="form-label fs-sm">{{ larafire_t('Port') }}</label>
                                <input type="number" name="smtp_port" id="smtp_port" class="form-control form-control-sm @error('smtp_port') is-invalid @enderror" value="{{ old('smtp_port', $smtp['port']) }}" min="1" max="65535">
                                @error('smtp_port')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="{{ larafire_col(6) }} mb-2">
                                <label for="smtp_encryption" class="form-label fs-sm">{{ larafire_t('Encryption') }}</label>
                                <select name="smtp_encryption" id="smtp_encryption" class="form-control form-control-sm select">
                                    <option value="tls" @selected(old('smtp_encryption', $smtp['encryption']) === 'tls')>{{ larafire_t('TLS (port 587)') }}</option>
                                    <option value="ssl" @selected(old('smtp_encryption', $smtp['encryption']) === 'ssl')>{{ larafire_t('SSL (port 465)') }}</option>
                                    <option value="none" @selected(old('smtp_encryption', $smtp['encryption']) === 'none')>{{ larafire_t('None') }}</option>
                                </select>
                            </div>
                            <div class="{{ larafire_col(6) }} mb-2">
                                <label for="smtp_username" class="form-label fs-sm">{{ larafire_t('Username') }}</label>
                                <input type="text" name="smtp_username" id="smtp_username" class="form-control form-control-sm" value="{{ old('smtp_username', $smtp['username']) }}" autocomplete="off">
                            </div>
                            <div class="{{ larafire_col(12) }} mb-2">
                                <label for="smtp_password" class="form-label fs-sm">{{ larafire_t('Password') }}</label>
                                <input type="password" name="smtp_password" id="smtp_password" class="form-control form-control-sm" value="" autocomplete="new-password"
                                    placeholder="{{ $smtp['password'] !== '' ? larafire_t('Saved. Leave blank to keep it.') : '' }}">
                            </div>
                            <div class="{{ larafire_col(6) }} mb-2">
                                <label for="smtp_from_address" class="form-label fs-sm">{{ larafire_t('Sender address') }}</label>
                                <input type="email" name="smtp_from_address" id="smtp_from_address" class="form-control form-control-sm @error('smtp_from_address') is-invalid @enderror" value="{{ old('smtp_from_address', $smtp['from_address']) }}" placeholder="security@example.com">
                                @error('smtp_from_address')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="{{ larafire_col(6) }} mb-2">
                                <label for="smtp_from_name" class="form-label fs-sm">{{ larafire_t('Sender name') }}</label>
                                <input type="text" name="smtp_from_name" id="smtp_from_name" class="form-control form-control-sm" value="{{ old('smtp_from_name', $smtp['from_name']) }}" placeholder="{{ config('app.name') }}">
                            </div>
                        </div>
                        <div class="form-text">{{ larafire_t('The password is stored encrypted with your app key.') }}</div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <button type="submit" class="btn btn-sm btn-light border py-0" formaction="{{ route('admin.firewall.settings.test-mail') }}" formnovalidate>
                            <i class="{{ larafire_icon('ph-paper-plane-tilt') }} me-1"></i> {{ larafire_t('Send test email') }}
                        </button>
                        <span class="fs-xs text-muted">{{ larafire_t('Uses the choice above, saved or not, and sends to the recipients.') }}</span>
                    </div>
                </div>
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        var source = document.getElementById('mail_source');
                        var fields = document.getElementById('lf_smtp_fields');
                        if (! source || ! fields) { return; }
                        var sync = function () { fields.classList.toggle('d-none', source.value !== 'larafire'); };
                        source.addEventListener('change', sync);
                        if (window.jQuery) { window.jQuery(source).on('change', sync); }
                        sync();
                    });
                </script>
            </x-form-section>
        </div>

        <div class="{{ larafire_col(6) }}">
            @php
                $isPreset = \Larafire\Support\ProtectionProfiles::isPreset(old('profile', $profile));
            @endphp
            <x-form-section :title="larafire_t('Detection rules')" :icon="larafire_icon('ph-sliders-horizontal')">
                <div id="lf_rules_managed" class="alert alert-info py-2 fs-sm {{ $isPreset ? '' : 'd-none' }}">
                    <i class="{{ larafire_icon('ph-info') }} me-1"></i>
                    {!! larafire_t('Managed by the :profile profile. Choose :custom above to change individual rules.', ['profile' => '<strong id="lf_rules_profile">'.e($profiles[old('profile', $profile)]['label'] ?? '').'</strong>', 'custom' => '<strong>'.e(larafire_t('Custom')).'</strong>']) !!}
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
                                @disabled($isPreset && in_array($name, \Larafire\Support\ProtectionProfiles::MANAGED_RULES, true))>
                            <label class="form-check-label" for="mw_{{ $name }}">
                                {{ $ruleLabels[$name] ?? strtoupper($name) }}
                            </label>
                        </div>
                    </div>
                    @endforeach
                </div>
                <div class="form-text mt-2">{!! larafire_t('Country and VPN are configured in the cards above and apply in every profile. Patterns remain in <code>config/firewall.php</code>; in Custom, auto-block thresholds do too.') !!}</div>
                <div class="form-text mt-1">
                    <a href="{{ route('admin.firewall.protection.index') }}">{{ larafire_t('Rule options, rate limits, threat feeds and security headers') }} →</a>
                </div>
            </x-form-section>
        </div>
    </div>

    @include('firewall::settings._report-style')

    <div class="{{ larafire_grid() }}">
        <div class="{{ larafire_col(6) }}">
            @include('firewall::settings._alerts')
        </div>
        <div class="{{ larafire_col(6) }}">
            @include('firewall::settings._reliability')
        </div>
    </div>

    <div class="d-flex justify-content-end mt-2">
        <x-primary-button class="px-5">
            <i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i> {{ larafire_t('Save settings') }}
        </x-primary-button>
    </div>
</form>

@include('firewall::settings._backup')

{{-- MCP Settings --}}
<div class="mt-4">
    @include('firewall::settings._mcp')
</div>

<div class="mt-4">
    @include('firewall::settings._updates')
</div>

@include('firewall::settings._country-picker')

@include('firewall::settings._save-modal')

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
            if (preset && ! (rule in preset)) {
                input.checked = !! customRules[rule];
                input.disabled = false;
            } else if (preset) {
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