@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ larafire_t('Dashboard') }}</span>
@endsection

@section('content')
<div class="larafire-dashboard">
@php
    $protectionPct = $stats['active_rules'] > 0
        ? min(100, (int) round(($stats['active_rules'] / max(1, count($ruleLabels))) * 100))
        : 0;
@endphp

{{-- Header with the LaraFire logo (host <x-page-header> components only take an icon name) --}}
<div class="larafire-overview-header d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <div class="min-w-0">
        {{-- [LaraFire logo] (v1.0.25) on one line, the tagline under it. --}}
        <div class="d-flex align-items-center gap-2">
            @if ($lfLogo = larafire_logo_src())
                <img src="{{ $lfLogo }}" alt="{{ larafire_t('LaraFire') }}" class="larafire-overview-logo flex-shrink-0" width="200" height="66">
                <h5 class="visually-hidden">{{ larafire_t('LaraFire Overview') }}</h5>
            @else
                <h5 class="mb-0 fw-bold lh-sm">{{ larafire_t('LaraFire Overview') }}</h5>
            @endif
            <span class="larafire-overview-version">v{{ $update['current'] ?? \Larafire\Support\LarafireVersion::current() }}</span>
        </div>
        <div class="text-muted fs-sm mt-1">{{ larafire_t('Live WAF posture, attack trends, and blocked traffic') }}</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if (larafire_can('View Firewall Logs'))
            <a href="{{ route('admin.firewall.logs.index') }}" class="btn btn-sm btn-light border">
                <i class="ph ph-list-bullets me-1"></i> {{ larafire_t('Attack Logs') }}
            </a>
        @endif
        @if (larafire_can('View Firewall IPs'))
            <a href="{{ route('admin.firewall.ips.index') }}" class="btn btn-sm btn-light border">
                <i class="ph ph-globe-hemisphere-west me-1"></i> {{ larafire_t('IP Lists') }}
            </a>
        @endif
        @if (larafire_can('Edit Firewall Settings'))
            <a href="{{ route('admin.firewall.settings.index') }}" class="btn btn-sm btn-primary">
                <i class="ph ph-gear me-1"></i> {{ larafire_t('Settings') }}
            </a>
        @endif
    </div>
</div>

@include('firewall::partials.update-banner', ['update' => $update ?? []])



{{-- Hero strip --}}
<div class="card border-0 shadow-sm mb-4 overflow-hidden">
    <div class="p-4" style="background: linear-gradient(135deg, rgba(3,105,161,.10) 0%, rgba(14,165,233,.06) 45%, rgba(34,197,94,.08) 100%);">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h5 class="mb-0 fw-bold text-sky-900" style="color:#0c4a6e;">{{ larafire_t('Web Application Firewall') }}</h5>
                    @if ($stats['enabled'])
                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                            <span class="d-inline-block rounded-circle bg-success me-1" style="width:7px;height:7px;"></span>
                            {{ larafire_t('Protection active') }}
                        </span>
                    @else
                        <span class="badge bg-secondary-subtle text-secondary border">{{ larafire_t('Disabled') }}</span>
                    @endif
                </div>
                <div class="text-muted fs-sm">
                    <i class="ph ph-calendar-blank me-1"></i>{{ larafire_t(':count attacks in last 7 days', ['count' => locale_number($stats['logs_week'])]) }}
                    <span class="mx-2 text-black-50">·</span>
                    <i class="ph ph-shield-warning me-1"></i>{{ larafire_t(':count high-severity today', ['count' => locale_number($stats['high_today'])]) }}
                    <span class="mx-2 text-black-50">·</span>
                    <i class="ph ph-lock-key me-1"></i>{{ larafire_t(':percent% rules enabled', ['percent' => locale_number($protectionPct)]) }}
                </div>
            </div>
            <div class="text-end">
                <div class="fs-xs text-muted text-uppercase fw-semibold mb-1">{{ larafire_t('Coverage') }}</div>
                <div class="progress" style="width:160px;height:8px;">
                    <div class="progress-bar bg-success" role="progressbar" style="width: {{ $protectionPct }}%;" aria-valuenow="{{ $protectionPct }}" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- KPI cards --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="dash-stat-card dash-stat-card-{{ $stats['enabled'] ? 'emerald' : 'rose' }} h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph ph-shield-check"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ $stats['enabled'] ? 'On' : 'Off' }}</div>
                    <div class="dash-stat-label">{{ larafire_t('WAF Status') }}</div>
                    <div class="dash-stat-meta">
                        <span class="dash-stat-dot dash-stat-dot-{{ $stats['enabled'] ? 'success' : 'danger' }}"></span>
                        {{ larafire_t('Master protection switch') }}
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dash-stat-card dash-stat-card-rose h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph ph-warning-octagon"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($stats['logs_today']) }}</div>
                    <div class="dash-stat-label">{{ larafire_t('Attacks Today') }}</div>
                    <div class="dash-stat-meta">
                        <span class="dash-stat-dot dash-stat-dot-danger"></span>
                        <span id="firewall-hour-count">{{ locale_number($stats['logs_hour']) }}</span> {{ larafire_t('last hour') }}
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dash-stat-card dash-stat-card-amber h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph ph-prohibit"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($stats['blacklist']) }}</div>
                    <div class="dash-stat-label">{{ larafire_t('Blocked IPs') }}</div>
                    <div class="dash-stat-meta">
                        <span class="dash-stat-dot dash-stat-dot-success"></span>
                        {{ larafire_t(':count whitelisted', ['count' => locale_number($stats['whitelist'])]) }}
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dash-stat-card dash-stat-card-sky h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph ph-sliders-horizontal"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($stats['active_rules']) }}</div>
                    <div class="dash-stat-label">{{ larafire_t('Active Rules') }}</div>
                    <div class="dash-stat-meta">
                        <span class="dash-stat-dot dash-stat-dot-success"></span>
                        {{ larafire_t('Detection middleware') }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@php
    $healthTone = match ($health['status']) {
        'critical' => [
            'mod' => 'critical',
            'icon' => 'ph-heartbeat',
            'color' => '#dc2626',
            'track' => 'rgba(254,202,202,.55)',
            'bar' => 'linear-gradient(90deg,#f87171,#dc2626)',
        ],
        'warn' => [
            'mod' => 'warn',
            'icon' => 'ph-activity',
            'color' => '#d97706',
            'track' => 'rgba(253,230,138,.55)',
            'bar' => 'linear-gradient(90deg,#fbbf24,#d97706)',
        ],
        default => [
            'mod' => 'ok',
            'icon' => 'ph-heartbeat',
            'color' => '#16a34a',
            'track' => 'rgba(187,247,208,.55)',
            'bar' => 'linear-gradient(90deg,#4ade80,#16a34a)',
        ],
    };
    $healthRing = max(0, min(100, (int) $health['score']));
    $healthDash = 2 * M_PI * 42;
    $healthOffset = $healthDash * (1 - ($healthRing / 100));
@endphp

{{--Operations panel: enable/disable, block/unblock, whitelist/unwhitelist, etc. --}}

@include('firewall::partials.operations')


{{-- Today: traffic, malicious activity and security actions, then the same per channel. --}}
@php
    $lfTrafficOff = ! $trafficSummary['tracking'];
    $lfTrafficCards = [
        ['title' => larafire_t('Overall HTTP traffic'), 'items' => [
            ['icon' => 'ph-globe-hemisphere-west', 'tone' => 'blue', 'value' => $lfTrafficOff ? null : $trafficSummary['requests'], 'label' => larafire_t('Requests')],
            ['icon' => 'ph-desktop', 'tone' => 'navy', 'value' => $lfTrafficOff ? null : $trafficSummary['sources'], 'label' => larafire_t('Sources')],
        ]],
        ['title' => larafire_t('Malicious activity'), 'items' => [
            ['icon' => 'ph-crosshair', 'tone' => 'violet', 'value' => $trafficSummary['assets'], 'label' => larafire_t('Assets targeted')],
            ['icon' => 'ph-detective', 'tone' => 'navy', 'value' => $trafficSummary['suspected'], 'label' => larafire_t('Suspected sources')],
        ]],
        ['title' => larafire_t('Security actions'), 'items' => [
            ['icon' => 'ph-check-circle', 'tone' => 'green', 'value' => $trafficSummary['prevents'], 'label' => larafire_t('Prevents')],
            ['icon' => 'ph-warning', 'tone' => 'amber', 'value' => $trafficSummary['detects'], 'label' => larafire_t('Detects')],
        ]],
    ];
    $lfChannelLabel = fn (string $c): string => match ($c) {
        '' => larafire_t('Unknown'),
        'api' => 'API',
        default => larafire_t(ucfirst($c)),
    };
@endphp
<div class="larafire-traffic-head d-flex align-items-center justify-content-between gap-2 mb-2">
    <div class="fw-semibold">{{ larafire_t('Traffic today') }}</div>
    @if ($lfTrafficOff)
        <span class="fs-xs text-muted">{{ larafire_t('Request counting is off. Turn it on in Settings.') }}</span>
    @endif
</div>
<div class="larafire-traffic-grid mb-3">
    @foreach ($lfTrafficCards as $card)
        <div class="card border-0 shadow-sm larafire-traffic-card">
            <div class="larafire-traffic-title">{{ $card['title'] }}</div>
            <div class="larafire-traffic-body">
                @foreach ($card['items'] as $item)
                    <div class="larafire-traffic-item" @if ($item['value'] !== null) title="{{ locale_number($item['value']) }} {{ $item['label'] }}" @endif>
                        <i class="ph {{ $item['icon'] }} larafire-tone-{{ $item['tone'] }}" aria-hidden="true"></i>
                        <span class="larafire-traffic-text">
                            <span class="larafire-traffic-number">{{ $item['value'] === null ? '—' : larafire_compact_number($item['value']) }}</span>
                            <span class="larafire-traffic-label">{{ $item['label'] }}</span>
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>

<div class="card border-0 shadow-sm mb-4 larafire-channel-stats">
    <div class="larafire-traffic-title">{{ larafire_t('Channel statistics') }}</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 larafire-channel-table">
            <thead>
                <tr>
                    <th>{{ larafire_t('Channel') }}</th>
                    <th>{{ larafire_t('Requests') }}</th>
                    <th>{{ larafire_t('Prevents') }}</th>
                    <th>{{ larafire_t('Bot prevents') }}</th>
                    <th>{{ larafire_t('High severity') }}</th>
                    <th>{{ larafire_t('Medium severity') }}</th>
                    <th>{{ larafire_t('Low severity') }}</th>
                    <th>{{ larafire_t('Detects') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($channelStats as $i => $row)
                    <tr class="{{ $i === 0 && ($row['requests'] > 0 || $row['prevents'] > 0) ? 'is-top' : '' }}">
                        <td class="fw-semibold">{{ $lfChannelLabel($row['channel']) }}</td>
                        <td title="{{ locale_number($row['requests']) }}">{{ $lfTrafficOff ? '—' : larafire_compact_number($row['requests']) }}</td>
                        @foreach (['prevents', 'bot_prevents', 'high', 'medium', 'low', 'detects'] as $col)
                            <td title="{{ locale_number($row[$col]) }}">{{ larafire_compact_number($row[$col]) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- At a glance: six totals with their period, each linking to the list behind it. --}}
@php
    $lfAllTime = larafire_t('(all time)');
    $lfYear = larafire_t('Last 12 months');
    $lfNow = larafire_t('Right now');
    $lfCanLogs = larafire_can('View Firewall Logs');
    $lfCanIps = larafire_can('View Firewall IPs');
    $lfInsightColumns = [
        [
            ['label' => larafire_t('Attacks blocked'), 'value' => $insights['attacks_blocked'], 'period' => $lfAllTime,
                'help' => larafire_t('Every request a firewall rule stopped since LaraFire was installed.'),
                'link' => $lfCanLogs ? [route('admin.firewall.logs.index'), larafire_t('View attack logs')] : null],
            ['label' => larafire_t('High-severity attacks'), 'value' => $insights['high_severity'], 'period' => $lfYear,
                'help' => larafire_t('Blocked attacks rated high severity, such as SQL injection or remote code attempts.'),
                'link' => $lfCanLogs ? [route('admin.firewall.logs.index', ['level' => 'high']), larafire_t('View high-severity logs')] : null],
        ],
        [
            ['label' => larafire_t('IPs auto-blocked'), 'value' => $insights['auto_blocked'], 'period' => $lfYear,
                'help' => larafire_t('IPs LaraFire added to the blacklist by itself after repeated attacks.'),
                'link' => $lfCanIps ? [route('admin.firewall.ip-history.index', ['action' => 'created', 'type' => 'blacklist']), larafire_t('View IP history')] : null],
            ['label' => larafire_t('Blocks released'), 'value' => $insights['blocks_released'], 'period' => $lfYear,
                'help' => larafire_t('Blocks that ended: removed from the blacklist, or temporary blocks that ran out.'),
                'link' => $lfCanIps ? [route('admin.firewall.ip-history.index', ['action' => 'deleted', 'type' => 'blacklist']), larafire_t('View released blocks')] : null],
        ],
        [
            ['label' => larafire_t('Countries attacking'), 'value' => $insights['countries'], 'period' => $lfYear,
                'help' => larafire_t('Different countries that attacks came from. Local network traffic is not counted.'),
                'link' => ['#larafire-country-charts', larafire_t('See country charts')]],
            ['label' => larafire_t('Trusted IPs'), 'value' => $insights['trusted_ips'], 'period' => $lfNow,
                'help' => larafire_t('Whitelisted IPs that skip every rule. Expired entries are not counted.'),
                'link' => $lfCanIps ? [route('admin.firewall.ips.index', ['type' => 'whitelist']), larafire_t('View whitelist')] : null],
        ],
    ];
@endphp
<div class="card border-0 shadow-sm mb-4 larafire-insights">
    <div class="card-body">
        <div class="larafire-insights-grid">
            @foreach ($lfInsightColumns as $column)
                <div class="larafire-insights-col">
                    @foreach ($column as $item)
                        <div class="larafire-insight">
                            <div class="larafire-insight-label">
                                {{ $item['label'] }}
                                <span class="larafire-insight-help" tabindex="0" role="img" title="{{ $item['help'] }}" aria-label="{{ $item['help'] }}">
                                    <i class="{{ larafire_icon('ph-info') }}"></i>
                                </span>
                            </div>
                            <div class="larafire-insight-value">
                                <span class="larafire-insight-number">{{ locale_number($item['value']) }}</span>
                                <span class="larafire-insight-period">{{ $item['period'] }}</span>
                            </div>
                            @if ($item['link'])
                                <a href="{{ $item['link'][0] }}" class="larafire-insight-link">{{ $item['link'][1] }}</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</div>

@if (($riskyIps ?? []) !== [] || ($campaigns ?? []) !== [])
    @include('firewall::partials.threat-insights', ['canBlock' => $canBlockCampaigns ?? false])
@endif

{{-- Firewall Health --}}
<div class="card border-0 shadow-sm mb-4 overflow-hidden firewall-health-card">
    <div class="firewall-health-shell">
        <div class="row g-3 align-items-stretch">
            <div class="col-md-5 col-lg-4 col-xl-3">
                <div class="firewall-health-score firewall-health-score-{{ $healthTone['mod'] }} h-100">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="firewall-health-score-icon">
                            <i class="ph {{ $healthTone['icon'] }}"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="fw-bold fs-sm" style="color:#0f172a;">{{ larafire_t('Firewall Health') }}</div>
                            <div class="fs-xs text-muted">{{ larafire_t('Posture score & checks') }}</div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-3 mb-2">
                        <div class="firewall-health-ring-wrap flex-shrink-0">
                            <svg class="firewall-health-ring" viewBox="0 0 96 96" aria-hidden="true">
                                <circle class="firewall-health-ring-track" cx="48" cy="48" r="42"></circle>
                                <circle class="firewall-health-ring-value" cx="48" cy="48" r="42"
                                    style="stroke: {{ $healthTone['color'] }}; stroke-dasharray: {{ $healthDash }}; stroke-dashoffset: {{ $healthOffset }};"></circle>
                            </svg>
                            <div class="firewall-health-ring-label">
                                <div class="firewall-health-ring-score" style="color: {{ $healthTone['color'] }};">
                                    {{ locale_number($health['score']) }}
                                </div>
                                <div class="firewall-health-ring-denom">/100</div>
                            </div>
                        </div>
                        <div class="min-w-0">
                            <span class="firewall-health-status-pill firewall-health-status-{{ $healthTone['mod'] }} mb-2">
                                {{ $health['label'] }}
                            </span>
                            <div class="firewall-health-meter mb-2" style="--health-track: {{ $healthTone['track'] }}; --health-bar: {{ $healthTone['bar'] }};">
                                <div class="firewall-health-meter-fill" style="width: {{ $health['score'] }}%;"></div>
                            </div>
                            <div class="firewall-health-meta justify-content-start">
                                <div>
                                    <span class="fw-semibold text-body">{{ locale_number($health['coverage']) }}%</span>
                                    <span class="text-muted"> {{ larafire_t('cov.') }}</span>
                                </div>
                                <div class="firewall-health-meta-dot" aria-hidden="true"></div>
                                <div>
                                    <span class="fw-semibold text-body" id="firewall-live-pressure">{{ locale_number($stats['logs_hour']) }}</span>
                                    <span class="text-muted"> {{ larafire_t('/hr') }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-7 col-lg-8 col-xl-9">
                <div class="row g-2 g-md-3">
                    @foreach ($health['checks'] as $check)
                        @php
                            $checkTone = match ($check['status']) {
                                'critical' => ['mod' => 'critical', 'icon' => 'ph-x-circle'],
                                'warn' => ['mod' => 'warn', 'icon' => 'ph-warning-circle'],
                                default => ['mod' => 'ok', 'icon' => 'ph-check-circle'],
                            };
                        @endphp
                        <div class="col-sm-6 col-xl-3">
                            <div class="firewall-health-check firewall-health-check-{{ $checkTone['mod'] }} h-100">
                                <div class="firewall-health-check-icon">
                                    <i class="ph {{ $checkTone['icon'] }}"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="firewall-health-check-title">{{ $check['label'] }}</div>
                                    <div class="firewall-health-check-detail">{{ $check['detail'] }}</div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Charts row --}}
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-primary bg-opacity-10 text-primary rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                            <i class="ph ph-chart-line-up"></i>
                        </div>
                        <div>
                            <div class="fw-semibold">{{ larafire_t('Attack trend') }}</div>
                            <div class="fs-xs text-muted">{{ larafire_t('Blocked requests over the last 14 days') }}</div>
                        </div>
                    </div>
                    <span class="badge bg-light text-muted border">{{ larafire_t('14-day') }}</span>
                </div>
            </div>
            <div class="card-body pt-2">
                <div id="firewall-trend-chart" style="height: 300px;"></div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-danger bg-opacity-10 text-danger rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                            <i class="ph ph-chart-pie-slice"></i>
                        </div>
                        <div>
                            <div class="fw-semibold">{{ larafire_t('By severity') }}</div>
                            <div class="fs-xs text-muted">{{ larafire_t('Threat level mix') }}</div>
                        </div>
                    </div>
                    <span class="badge bg-light text-muted border">{{ larafire_t('Levels') }}</span>
                </div>
            </div>
            <div class="card-body pt-2">
                <div id="firewall-level-chart" style="height: 300px;"></div>
            </div>
        </div>
    </div>
</div>

{{-- Where attacks come from: top countries (bar) and their share (pie). --}}
<div class="row g-3 mb-4" id="larafire-country-charts">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;background:rgba(20,184,166,.12);color:#0f766e;">
                            <i class="ph ph-globe-hemisphere-east"></i>
                        </div>
                        <div>
                            <div class="fw-semibold">{{ larafire_t('Attacks by country') }}</div>
                            <div class="fs-xs text-muted">{{ larafire_t('Countries attacks come from') }}</div>
                        </div>
                    </div>
                    <span class="badge bg-light text-muted border">{{ larafire_t('Sources') }}</span>
                </div>
            </div>
            <div class="card-body pt-2">
                <div id="firewall-country-bar-chart" style="height: 320px;"></div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;background:rgba(139,92,246,.12);color:#6d28d9;">
                            <i class="ph ph-chart-pie-slice"></i>
                        </div>
                        <div>
                            <div class="fw-semibold">{{ larafire_t('Country share') }}</div>
                            <div class="fs-xs text-muted">{{ larafire_t('Share of attacks per country') }}</div>
                        </div>
                    </div>
                    <span class="badge bg-light text-muted border">{{ larafire_t('Share') }}</span>
                </div>
            </div>
            <div class="card-body pt-2">
                <div id="firewall-country-pie-chart" style="height: 320px;"></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-sky bg-opacity-10 text-primary rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;background:rgba(14,165,233,.12);">
                            <i class="ph ph-target"></i>
                        </div>
                        <div>
                            <div class="fw-semibold">{{ larafire_t('Attacks by rule') }}</div>
                            <div class="fs-xs text-muted">{{ larafire_t('Which WAF rules fire most') }}</div>
                        </div>
                    </div>
                    <span class="badge bg-light text-muted border">{{ larafire_t('Composition') }}</span>
                </div>
            </div>
            <div class="card-body pt-2">
                <div id="firewall-rule-chart" style="height: 320px;"></div>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-amber bg-opacity-10 rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;background:rgba(245,158,11,.12);color:#b45309;">
                            <i class="ph ph-globe"></i>
                        </div>
                        <div>
                            <div class="fw-semibold">{{ larafire_t('Top attacking IPs') }}</div>
                            <div class="fs-xs text-muted">{{ larafire_t('Highest hit volume sources') }}</div>
                        </div>
                    </div>
                    <span class="badge bg-light text-muted border">{{ larafire_t('Sources') }}</span>
                </div>
            </div>
            <div class="card-body pt-2">
                <div id="firewall-ip-chart" style="height: 320px;"></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-primary bg-opacity-10 text-primary rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                            <i class="ph ph-clock-afternoon"></i>
                        </div>
                        <div>
                            <div class="fw-semibold">{{ larafire_t('Hourly attack pattern') }}</div>
                            <div class="fs-xs text-muted">{{ larafire_t('Distribution by hour of day (last 7 days)') }}</div>
                        </div>
                    </div>
                    <span class="badge bg-light text-muted border">{{ larafire_t('24h profile') }}</span>
                </div>
            </div>
            <div class="card-body pt-2">
                <div id="firewall-hour-chart" style="height: 240px;"></div>
            </div>
        </div>
    </div>
</div>

{{-- Live attacks + side lists --}}
<div class="row g-3">
    <div class="col-xl-8">
        <div class="card border-0 shadow-sm h-100 overflow-hidden firewall-live-card">
            <div class="firewall-live-header px-3 py-2">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <div class="firewall-live-icon flex-shrink-0">
                            <i class="ph ph-broadcast"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="fw-semibold" style="color:#0f172a;">{{ larafire_t('Live attacks') }}</span>
                                <span class="firewall-live-pill">
                                    <span class="firewall-live-dot"></span>
                                    {{ larafire_t('Live') }}
                                </span>
                            </div>
                            <div class="fs-xs text-muted text-truncate">
                                {{ larafire_t('Auto-refresh') }} · {!! larafire_t(':count/hr', ['count' => '<strong id="firewall-live-feed-hour">'.e(locale_number($stats['logs_hour'])).'</strong>']) !!}
                            </div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="firewall-live-status" id="firewall-live-status">
                            <i class="ph ph-arrows-clockwise me-1"></i> {{ larafire_t('Watching…') }}
                        </span>
                        @if (larafire_can('View Firewall Logs'))
                            <a href="{{ route('admin.firewall.logs.index') }}" class="btn btn-sm btn-light border py-1">
                                {{ larafire_t('View all') }}
                            </a>
                        @endif
                    </div>
                </div>
            </div>

            <div class="firewall-live-stream" id="firewall-live-body">
                @forelse ($recentLogs as $log)
                    @php
                        $level = strtolower((string) $log->level);
                        $levelTone = match ($level) {
                            'high' => 'high',
                            'low' => 'low',
                            default => 'medium',
                        };
                        $isBlocked = ! empty($blockedIps[$log->ip] ?? false);
                        $ruleLabel = $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware);
                    @endphp
                    <article class="firewall-attack-item firewall-attack-{{ $levelTone }}"
                        data-log-id="{{ $log->id }}"
                        data-ip="{{ $log->ip }}">
                        <div class="firewall-attack-accent" aria-hidden="true"></div>
                        <div class="firewall-attack-body">
                            <div class="firewall-attack-ip">
                                @if (larafire_can('View Firewall Logs'))
                                    <a href="{{ route('admin.firewall.logs.index', ['ip' => $log->ip]) }}" class="text-decoration-none">{{ $log->ip }}</a>
                                @else
                                    {{ $log->ip }}
                                @endif
                            </div>
                            <div class="firewall-attack-rule text-truncate" title="{{ $ruleLabel }}">
                                @if ($log->channel)
                                    <span class="firewall-channel-chip firewall-channel-{{ $log->channel }}">{{ strtoupper($log->channel) }}</span>
                                @endif
                                {{ $ruleLabel }}
                            </div>
                            <div class="firewall-attack-meta text-truncate" title="{{ $log->url }}">
                                <span>{{ $log->created_at?->diffForHumans() }}</span>
                                <span class="firewall-attack-sep">·</span>
                                <span><x-truncated-text :text="$log->url" :limit="40" /></span>
                            </div>
                            <div class="firewall-attack-actions">
                                <span class="firewall-level-chip firewall-level-{{ $levelTone }}">{{ larafire_t(ucfirst($levelTone)) }}</span>
                                @if ($isBlocked)
                                    <span class="firewall-blocked-chip">{{ larafire_t('Blocked') }}</span>
                                @elseif (larafire_can('Create Firewall IP'))
                                    <button type="button"
                                        class="btn btn-sm firewall-block-btn firewall-quick-block"
                                        data-ip="{{ $log->ip }}"
                                        title="{{ larafire_t('Blacklist this IP for 24 hours') }}">
                                        {{ larafire_t('Block') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="firewall-live-empty text-center text-muted py-4 px-3">
                        <div class="fw-semibold text-body mb-1">{{ larafire_t('All quiet') }}</div>
                        <div class="fs-xs">{{ larafire_t('No attacks logged yet.') }}</div>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card border-0 shadow-sm mb-3 overflow-hidden">
            <div class="card-header border-0 bg-transparent pt-3 pb-2 px-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded d-flex align-items-center justify-content-center" style="width:34px;height:34px;background:rgba(239,68,68,.1);color:#dc2626;">
                        <i class="ph ph-globe-hemisphere-west"></i>
                    </div>
                    <div>
                        <div class="fw-semibold">{{ larafire_t('Top attacking IPs') }}</div>
                        <div class="fs-xs text-muted">{{ larafire_t('Highest hit volume') }}</div>
                    </div>
                </div>
            </div>
            <div class="card-body pt-1 px-3 pb-3">
                @forelse ($topIps as $index => $row)
                    @php
                        $maxTop = max(1, (int) $topIps->max('hits'));
                        $topPct = (int) round(((int) $row->hits / $maxTop) * 100);
                    @endphp
                    <div class="firewall-side-row">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <span class="firewall-rank">{{ locale_number($index + 1) }}</span>
                                <span class="font-monospace small text-truncate">{{ $row->ip }}</span>
                            </div>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">{{ locale_number($row->hits) }}</span>
                        </div>
                        <div class="progress" style="height:4px;">
                            <div class="progress-bar bg-danger" style="width: {{ $topPct }}%;"></div>
                        </div>
                    </div>
                @empty
                    <div class="text-muted fs-sm py-3">{{ larafire_t('No data') }}</div>
                @endforelse
            </div>
        </div>

        <div class="card border-0 shadow-sm overflow-hidden">
            <div class="card-header border-0 bg-transparent pt-3 pb-2 px-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded d-flex align-items-center justify-content-center" style="width:34px;height:34px;background:rgba(3,105,161,.1);color:#0369a1;">
                        <i class="ph ph-target"></i>
                    </div>
                    <div>
                        <div class="fw-semibold">{{ larafire_t('By rule') }}</div>
                        <div class="fs-xs text-muted">{{ larafire_t('Detection volume') }}</div>
                    </div>
                </div>
            </div>
            <div class="card-body pt-1 px-3 pb-3">
                @forelse ($byMiddleware as $row)
                    @php
                        $maxHits = max(1, (int) $byMiddleware->max('hits'));
                        $pct = (int) round(((int) $row->hits / $maxHits) * 100);
                    @endphp
                    <div class="firewall-side-row">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="small text-truncate">{{ $ruleLabels[$row->middleware] ?? strtoupper((string) $row->middleware) }}</span>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">{{ locale_number($row->hits) }}</span>
                        </div>
                        <div class="progress" style="height:4px;">
                            <div class="progress-bar" style="width: {{ $pct }}%;background:linear-gradient(90deg,#0369a1,#38bdf8);"></div>
                        </div>
                    </div>
                @empty
                    <div class="text-muted fs-sm py-3">{{ larafire_t('No data') }}</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
</div>
@endsection

@push('styles')
<style>
.larafire-dashboard .larafire-overview-logo { height: 44px; width: auto; display: block; }
.larafire-dashboard .larafire-overview-header h5 { font-size: 1.15rem; color: #0f172a; }
.larafire-dashboard .larafire-overview-version {
    display: inline-block; flex-shrink: 0; padding: .1rem .5rem; border-radius: 999px;
    font-size: .72rem; font-weight: 600; vertical-align: middle;
    color: #c2410c; background: rgba(249, 115, 22, .12); border: 1px solid rgba(249, 115, 22, .25);
}
[data-color-theme="dark"] .larafire-dashboard .larafire-overview-header h5 { color: var(--body-color, #e2e8f0); }
@media (max-width: 575.98px) { .larafire-dashboard .larafire-overview-logo { height: 34px; } }
.larafire-dashboard .larafire-traffic-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; }
.larafire-dashboard .larafire-traffic-card { margin: 0; overflow: hidden; }
.larafire-dashboard .larafire-traffic-title { padding: .55rem .9rem; font-size: .82rem; color: #475569; border-bottom: 1px dashed rgba(100, 116, 139, .25); }
.larafire-dashboard .larafire-traffic-body { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-around; gap: .75rem 1rem; padding: 1.15rem .9rem; }
.larafire-dashboard .larafire-traffic-item { display: flex; align-items: center; gap: .55rem; min-width: 0; }
.larafire-dashboard .larafire-traffic-item > i { font-size: 1.9rem; line-height: 1; }
.larafire-dashboard .larafire-traffic-number { font-size: 1.75rem; font-weight: 400; line-height: 1; color: #1e293b; font-variant-numeric: tabular-nums; }
.larafire-dashboard .larafire-traffic-text { display: flex; flex-direction: column; gap: .3rem; min-width: 0; }
.larafire-dashboard .larafire-traffic-label { font-size: .82rem; color: #475569; white-space: nowrap; }
.larafire-dashboard .larafire-tone-blue { color: #1d4ed8; }
.larafire-dashboard .larafire-tone-navy { color: #1e3a8a; }
.larafire-dashboard .larafire-tone-violet { color: #4338ca; }
.larafire-dashboard .larafire-tone-green { color: #16a34a; }
.larafire-dashboard .larafire-tone-amber { color: #f59e0b; }
.larafire-dashboard .larafire-channel-table { font-size: .82rem; }
.larafire-dashboard .larafire-channel-table thead th { background: #334155; color: #fff; font-weight: 600; border: 0; padding: .5rem .75rem; white-space: nowrap; }
.larafire-dashboard .larafire-channel-table thead th + th { border-inline-start: 1px solid rgba(255, 255, 255, .15); }
.larafire-dashboard .larafire-channel-table td { padding: .45rem .75rem; border-color: rgba(100, 116, 139, .12); font-variant-numeric: tabular-nums; }
.larafire-dashboard .larafire-channel-table tbody tr:nth-child(even) td { background: rgba(100, 116, 139, .05); }
.larafire-dashboard .larafire-channel-table tbody tr.is-top td { background: rgba(59, 130, 246, .14); }
[data-color-theme="dark"] .larafire-dashboard .larafire-traffic-number { color: var(--body-color, #e2e8f0); }
@media (max-width: 991.98px) { .larafire-dashboard .larafire-traffic-grid { grid-template-columns: 1fr; } }
.larafire-dashboard .larafire-insights-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.larafire-dashboard .larafire-insights-col { display: flex; flex-direction: column; gap: 1.5rem; padding: .25rem 1.5rem; }
.larafire-dashboard .larafire-insights-col + .larafire-insights-col { border-inline-start: 1px solid rgba(100, 116, 139, .22); }
.larafire-dashboard .larafire-insights-col:first-child { padding-inline-start: .25rem; }
.larafire-dashboard .larafire-insight-label { display: flex; align-items: center; gap: .4rem; font-weight: 700; font-size: .9rem; color: #0f172a; }
.larafire-dashboard .larafire-insight-help { display: inline-flex; color: #0f172a; cursor: help; font-size: 1rem; line-height: 1; }
.larafire-dashboard .larafire-insight-help:focus-visible { outline: 2px solid #6366f1; border-radius: 50%; }
.larafire-dashboard .larafire-insight-value { display: flex; align-items: baseline; gap: .5rem; margin: .4rem 0 .25rem; }
.larafire-dashboard .larafire-insight-number { font-size: 1.35rem; font-weight: 500; line-height: 1.2; color: #0f172a; }
.larafire-dashboard .larafire-insight-period { font-size: .72rem; color: #475569; }
.larafire-dashboard .larafire-insight-link { font-size: .85rem; color: #1d4ed8; text-decoration: underline; text-underline-offset: 2px; }
.larafire-dashboard .larafire-insight-link:hover { color: #1e3a8a; }
[data-color-theme="dark"] .larafire-dashboard .larafire-insight-label,
[data-color-theme="dark"] .larafire-dashboard .larafire-insight-help,
[data-color-theme="dark"] .larafire-dashboard .larafire-insight-number { color: var(--body-color, #e2e8f0); }
[data-color-theme="dark"] .larafire-dashboard .larafire-insight-link { color: #93c5fd; }
@media (max-width: 767.98px) {
    .larafire-dashboard .larafire-insights-grid { grid-template-columns: 1fr; }
    .larafire-dashboard .larafire-insights-col { padding: 0; }
    .larafire-dashboard .larafire-insights-col + .larafire-insights-col { border-inline-start: 0; border-top: 1px solid rgba(100, 116, 139, .22); padding-top: 1.25rem; margin-top: 1.25rem; }
}
/* KPI cards (shipped with LaraFire so the design does not depend on the host's CSS) */
.larafire-dashboard .dash-stat-card {
    position: relative;
    overflow: hidden;
    border-radius: 1rem;
    background: var(--white, #fff);
    border: 1px solid rgba(148, 163, 184, 0.16);
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.05);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.larafire-dashboard .dash-stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 18px 36px rgba(15, 23, 42, 0.1);
}
.larafire-dashboard .dash-stat-card-accent {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: var(--dash-accent, #6366f1);
}
.larafire-dashboard .dash-stat-card-body {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    padding: 1.2rem 1.2rem 1rem;
}
.larafire-dashboard .dash-stat-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3rem;
    height: 3rem;
    border-radius: 0.9rem;
    background: var(--dash-accent-bg, rgba(99, 102, 241, 0.12));
    color: var(--dash-accent, #6366f1);
    font-size: 1.45rem;
    flex-shrink: 0;
    box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.45);
}
.larafire-dashboard .dash-stat-value {
    font-size: 1.75rem;
    font-weight: 700;
    line-height: 1.1;
    color: #0f172a;
}
.larafire-dashboard .dash-stat-label {
    margin-top: 0.15rem;
    font-size: 0.82rem;
    color: #64748b;
}
.larafire-dashboard .dash-stat-meta {
    margin-top: 0.45rem;
    font-size: 0.76rem;
    color: #94a3b8;
}
.larafire-dashboard .dash-stat-dot {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 999px;
    margin-right: 0.25rem;
    vertical-align: middle;
}
.larafire-dashboard .dash-stat-dot-success {
    background: #10b981;
    box-shadow: 0 0 8px rgba(16, 185, 129, 0.55);
}
.larafire-dashboard .dash-stat-sparkline {
    opacity: 0.85;
}
.larafire-dashboard .dash-stat-card-primary {
    --dash-accent: #6366f1;
    --dash-accent-bg: rgba(99, 102, 241, 0.12);
}
.larafire-dashboard .dash-stat-card-amber {
    --dash-accent: #f59e0b;
    --dash-accent-bg: rgba(245, 158, 11, 0.14);
}
.larafire-dashboard .dash-stat-card-cyan {
    --dash-accent: #06b6d4;
    --dash-accent-bg: rgba(6, 182, 212, 0.12);
}
.larafire-dashboard .dash-stat-card-emerald {
    --dash-accent: #10b981;
    --dash-accent-bg: rgba(16, 185, 129, 0.12);
}
.larafire-dashboard .dash-stat-card-violet {
    --dash-accent: #8b5cf6;
    --dash-accent-bg: rgba(139, 92, 246, 0.12);
}
.larafire-dashboard .dash-stat-card-rose {
    --dash-accent: #f43f5e;
    --dash-accent-bg: rgba(244, 63, 94, 0.12);
}
.larafire-dashboard .dash-stat-card-sky {
    --dash-accent: #0ea5e9;
    --dash-accent-bg: rgba(14, 165, 233, 0.12);
}
.larafire-dashboard .dash-stat-card-sky .dash-stat-value {
    font-size: 1.55rem;
    letter-spacing: -0.03em;
    white-space: nowrap;
}
.larafire-dashboard .dash-stat-dot-warning {
    background: #f59e0b;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.2);
}

[data-color-theme="dark"] .larafire-dashboard .dash-stat-card { background: var(--gray-200, #1e293b); border-color: rgba(148, 163, 184, 0.14); }
[data-color-theme="dark"] .larafire-dashboard .dash-stat-value { color: var(--body-color, #e2e8f0); }

.firewall-health-card {
    background: #fff;
}
.firewall-health-shell {
    padding: .85rem;
    background:
        radial-gradient(90% 120% at 0% 0%, rgba(14,165,233,.08), transparent 45%),
        radial-gradient(70% 100% at 100% 0%, rgba(34,197,94,.07), transparent 42%),
        linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
}
.firewall-health-score {
    position: relative;
    border-radius: 14px;
    padding: .75rem .8rem;
    border: 1px solid rgba(148,163,184,.18);
    background: linear-gradient(160deg, rgba(255,255,255,.92), rgba(240,249,255,.88));
    box-shadow: inset 0 1px 0 rgba(255,255,255,.8);
    overflow: hidden;
}
.firewall-health-score-warn {
    background: linear-gradient(160deg, rgba(255,251,235,.95), rgba(255,247,237,.88));
}
.firewall-health-score-critical {
    background: linear-gradient(160deg, rgba(254,242,242,.95), rgba(255,241,242,.88));
}
.firewall-health-score-ok {
    background: linear-gradient(160deg, rgba(240,253,244,.95), rgba(240,249,255,.88));
}
.firewall-health-score-icon {
    width: 30px;
    height: 30px;
    border-radius: 9px;
    display: grid;
    place-items: center;
    font-size: .95rem;
    color: #0369a1;
    background: rgba(224,242,254,.95);
    border: 1px solid rgba(125,211,252,.45);
}
.firewall-health-score-warn .firewall-health-score-icon {
    color: #d97706;
    background: rgba(254,243,199,.95);
    border-color: rgba(252,211,77,.55);
}
.firewall-health-score-critical .firewall-health-score-icon {
    color: #dc2626;
    background: rgba(254,226,226,.95);
    border-color: rgba(252,165,165,.55);
}
.firewall-health-ring-wrap {
    position: relative;
    width: 72px;
    height: 72px;
}
.firewall-health-ring {
    width: 100%;
    height: 100%;
    transform: rotate(-90deg);
}
.firewall-health-ring-track,
.firewall-health-ring-value {
    fill: none;
    stroke-width: 8;
}
.firewall-health-ring-track {
    stroke: rgba(226,232,240,.95);
}
.firewall-health-ring-value {
    stroke-linecap: round;
    transition: stroke-dashoffset .6s ease;
}
.firewall-health-ring-label {
    position: absolute;
    inset: 0;
    display: grid;
    place-content: center;
    text-align: center;
    line-height: 1;
}
.firewall-health-ring-score {
    font-size: 1.15rem;
    font-weight: 780;
    letter-spacing: -.03em;
}
.firewall-health-ring-denom {
    margin-top: .1rem;
    font-size: .62rem;
    font-weight: 600;
    color: #94a3b8;
}
.firewall-health-status-pill {
    display: inline-flex;
    align-items: center;
    padding: .18rem .5rem;
    border-radius: 999px;
    font-size: .68rem;
    font-weight: 650;
    border: 1px solid transparent;
}
.firewall-health-status-ok {
    color: #15803d;
    background: rgba(220,252,231,.95);
    border-color: rgba(134,239,172,.7);
}
.firewall-health-status-warn {
    color: #b45309;
    background: rgba(254,243,199,.95);
    border-color: rgba(252,211,77,.7);
}
.firewall-health-status-critical {
    color: #b91c1c;
    background: rgba(254,226,226,.95);
    border-color: rgba(252,165,165,.7);
}
.firewall-health-meter {
    height: 5px;
    border-radius: 999px;
    background: var(--health-track);
    overflow: hidden;
}
.firewall-health-meter-fill {
    height: 100%;
    border-radius: inherit;
    background: var(--health-bar);
}
.firewall-health-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .25rem .4rem;
    font-size: .68rem;
}
.firewall-health-meta-dot {
    width: 3px;
    height: 3px;
    border-radius: 50%;
    background: #cbd5e1;
}
.firewall-health-check {
    display: flex;
    align-items: flex-start;
    gap: .55rem;
    padding: .7rem .7rem;
    border-radius: 12px;
    border: 1px solid transparent;
    transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    min-height: 100%;
}
.firewall-health-check:hover {
    transform: translateY(-1px);
    box-shadow: 0 8px 16px rgba(15,23,42,.05);
}
.firewall-health-check-ok {
    background: linear-gradient(160deg, rgba(240,253,244,.95), rgba(220,252,231,.55));
    border-color: rgba(134,239,172,.45);
}
.firewall-health-check-warn {
    background: linear-gradient(160deg, rgba(255,251,235,.95), rgba(254,243,199,.55));
    border-color: rgba(252,211,77,.5);
}
.firewall-health-check-critical {
    background: linear-gradient(160deg, rgba(254,242,242,.95), rgba(254,226,226,.55));
    border-color: rgba(252,165,165,.5);
}
.firewall-health-check-icon {
    width: 24px;
    height: 24px;
    border-radius: 8px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    font-size: .85rem;
}
.firewall-health-check-ok .firewall-health-check-icon {
    color: #16a34a;
    background: rgba(187,247,208,.55);
}
.firewall-health-check-warn .firewall-health-check-icon {
    color: #d97706;
    background: rgba(253,230,138,.55);
}
.firewall-health-check-critical .firewall-health-check-icon {
    color: #dc2626;
    background: rgba(254,202,202,.55);
}
.firewall-health-check-title {
    font-size: .78rem;
    font-weight: 700;
    color: #0f172a;
    margin-bottom: .1rem;
}
.firewall-health-check-detail {
    font-size: .68rem;
    line-height: 1.3;
    color: #64748b;
}
@media (max-width: 767.98px) {
    .firewall-health-score > .d-flex.align-items-center.gap-3 {
        flex-direction: row;
    }
}
@media (prefers-reduced-motion: reduce) {
    .firewall-health-check,
    .firewall-health-ring-value {
        transition: none !important;
    }
}

.firewall-live-card {
    background: #fff;
}
.firewall-live-header {
    background:
        radial-gradient(120% 140% at 100% 0%, rgba(239,68,68,.10), transparent 55%),
        linear-gradient(135deg, rgba(3,105,161,.08) 0%, rgba(255,255,255,.9) 55%, rgba(14,165,233,.06) 100%);
    border-bottom: 1px solid rgba(148,163,184,.18);
}
.firewall-live-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #dc2626;
    background: rgba(254,226,226,.9);
    border: 1px solid rgba(252,165,165,.45);
    font-size: .95rem;
}
.firewall-live-pill {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    padding: .1rem .45rem;
    border-radius: 999px;
    font-size: .65rem;
    font-weight: 650;
    color: #b91c1c;
    background: rgba(254,226,226,.9);
    border: 1px solid rgba(252,165,165,.55);
}
.firewall-live-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #ef4444;
    display: inline-block;
    animation: firewallLivePulse 1.4s ease-in-out infinite;
}
.firewall-live-status {
    display: inline-flex;
    align-items: center;
    padding: .2rem .55rem;
    border-radius: 999px;
    font-size: .68rem;
    color: #64748b;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
}
.firewall-live-stream {
    max-height: 520px;
    overflow: auto;
    padding: 0;
    background: #fff;
}
.firewall-attack-item {
    position: relative;
    display: flex;
    border-bottom: 1px solid #f1f5f9;
    background: #fff;
    transition: background .15s ease;
}
.firewall-attack-item:last-child { border-bottom: 0; }
.firewall-attack-item:hover { background: #f8fafc; }
.firewall-attack-accent {
    width: 3px;
    flex-shrink: 0;
    background: #f59e0b;
}
.firewall-attack-high .firewall-attack-accent { background: #ef4444; }
.firewall-attack-medium .firewall-attack-accent { background: #f59e0b; }
.firewall-attack-low .firewall-attack-accent { background: #94a3b8; }
.firewall-attack-body {
    flex: 1;
    min-width: 0;
    display: grid;
    grid-template-columns: minmax(110px, 1.1fr) minmax(120px, 1.4fr) minmax(140px, 1.8fr) auto;
    gap: .55rem .75rem;
    align-items: center;
    padding: .55rem .75rem;
}
.firewall-attack-ip {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-weight: 650;
    font-size: .8rem;
    letter-spacing: -.01em;
    white-space: nowrap;
}
.firewall-attack-ip a { color: #0369a1; }
.firewall-attack-ip a:hover { color: #0c4a6e; }
.firewall-attack-rule {
    font-size: .72rem;
    font-weight: 600;
    color: #334155;
    display: flex;
    align-items: center;
    gap: .35rem;
    min-width: 0;
}
.firewall-channel-chip {
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
    border-radius: 3px;
    font-size: .58rem;
    font-weight: 700;
    letter-spacing: .03em;
    padding: .08rem .3rem;
    border: 1px solid transparent;
}
.firewall-channel-web {
    color: #1d4ed8;
    background: #eff6ff;
    border-color: #bfdbfe;
}
.firewall-channel-mobile {
    color: #0369a1;
    background: #f0f9ff;
    border-color: #bae6fd;
}
.firewall-channel-api {
    color: #334155;
    background: #f1f5f9;
    border-color: #cbd5e1;
}
.firewall-attack-meta {
    display: flex;
    align-items: center;
    gap: .25rem;
    color: #64748b;
    font-size: .7rem;
    min-width: 0;
}
.firewall-attack-sep { opacity: .5; }
.firewall-attack-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: .35rem;
    flex-shrink: 0;
}
.firewall-level-chip,
.firewall-blocked-chip {
    display: inline-flex;
    align-items: center;
    border-radius: 4px;
    font-size: .65rem;
    font-weight: 650;
    padding: .12rem .4rem;
    border: 1px solid transparent;
    text-transform: uppercase;
    letter-spacing: .02em;
}
.firewall-level-high {
    color: #991b1b;
    background: #fef2f2;
    border-color: #fecaca;
}
.firewall-level-medium {
    color: #9a3412;
    background: #fff7ed;
    border-color: #fed7aa;
}
.firewall-level-low {
    color: #475569;
    background: #f1f5f9;
    border-color: #e2e8f0;
}
.firewall-blocked-chip {
    color: #166534;
    background: #f0fdf4;
    border-color: #bbf7d0;
}
.firewall-block-btn {
    border-radius: 4px !important;
    border: 1px solid #fecaca !important;
    color: #b91c1c !important;
    background: #fff !important;
    font-weight: 600;
    font-size: .68rem !important;
    line-height: 1.2 !important;
    padding: .15rem .45rem !important;
}
.firewall-block-btn:hover,
.firewall-block-btn:focus {
    background: #fef2f2 !important;
    color: #991b1b !important;
}
.firewall-live-row-new {
    animation: firewallLiveFlash .7s ease-out;
}
.firewall-side-row {
    padding: .5rem .1rem;
    border-bottom: 1px solid #f1f5f9;
}
.firewall-side-row:last-child { border-bottom: 0; }
.firewall-rank {
    min-width: 1.35rem;
    height: 1.35rem;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: .65rem;
    font-weight: 700;
    color: #64748b;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
}
@keyframes firewallLivePulse {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: .35; transform: scale(.85); }
}
@keyframes firewallLiveFlash {
    from { background: #fef2f2; }
    to { background: #fff; }
}
@media (max-width: 991.98px) {
    .firewall-attack-body {
        grid-template-columns: minmax(100px, 1.2fr) minmax(0, 1.5fr) auto;
    }
    .firewall-attack-meta {
        grid-column: 1 / -1;
        order: 4;
    }
}
@media (max-width: 575.98px) {
    .firewall-attack-body {
        grid-template-columns: 1fr auto;
        gap: .35rem .5rem;
        padding: .55rem .65rem;
    }
    .firewall-attack-rule,
    .firewall-attack-meta {
        grid-column: 1 / -1;
    }
    .firewall-live-stream {
        max-height: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .firewall-live-dot,
    .firewall-live-row-new,
    .firewall-attack-item {
        animation: none !important;
        transition: none !important;
    }
}
</style>
@endpush

@php
    $lfText = [
        'blocked' => larafire_t('Blocked'),
        'block' => larafire_t('Block'),
        'blockTitle' => larafire_t('Blacklist this IP for 24 hours'),
        'justNow' => larafire_t('just now'),
        'updatedJustNow' => larafire_t('Updated just now'),
        'reconnect' => larafire_t('Reconnect…'),
        'pollFailed' => larafire_t('Live poll failed'),
        'blockFailed' => larafire_t('Could not block IP'),
        'quickBlockFailed' => larafire_t('Quick block failed'),
        'blockedIp' => larafire_t('Blocked :ip'),
        'levels' => ['critical' => larafire_t('Critical'), 'high' => larafire_t('High'), 'medium' => larafire_t('Medium'), 'low' => larafire_t('Low')],
    ];
@endphp
@push('scripts')
@include('firewall::partials.echarts-loader')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const useBanglaDigits = @json(larafire_is_bangla_locale());
    const toLocaleDigits = (value) => {
        if (! useBanglaDigits) {
            return String(value);
        }
        return String(value).replace(/\d/g, (digit) => '০১২৩৪৫৬৭৮৯'[Number(digit)]);
    };

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const liveUrl = @json(route('admin.firewall.live-attacks'));
    const quickBlockUrl = @json(route('admin.firewall.ips.quick-block'));
    const logsIndexUrl = @json(route('admin.firewall.logs.index'));
    const canQuickBlock = @json(larafire_can('Create Firewall IP'));
    const lfText = @json($lfText);
    const canViewLogs = @json(larafire_can('View Firewall Logs'));
    let latestLogId = @json((int) $latestLogId);
    const liveBody = document.getElementById('firewall-live-body');
    const liveStatus = document.getElementById('firewall-live-status');

    const truncate = (text, limit = 48) => {
        const value = String(text || '');
        return value.length > limit ? `${value.slice(0, limit)}…` : value;
    };

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    const levelTone = (level) => {
        const normalized = String(level || 'medium').toLowerCase();
        if (normalized === 'high') return 'high';
        if (normalized === 'low') return 'low';
        return 'medium';
    };

    const actionHtml = (attack) => {
        if (attack.is_blocked) {
            return '<span class="firewall-blocked-chip">' + escapeHtml(lfText.blocked) + '</span>';
        }
        if (! canQuickBlock || ! attack.ip) {
            return '';
        }
        return `<button type="button" class="btn btn-sm firewall-block-btn firewall-quick-block" data-ip="${escapeHtml(attack.ip)}" title="${escapeHtml(lfText.blockTitle)}">${escapeHtml(lfText.block)}</button>`;
    };

    const ipHtml = (ip) => {
        const safe = escapeHtml(ip);
        if (! canViewLogs || ! ip) {
            return safe;
        }
        return `<a href="${logsIndexUrl}?ip=${encodeURIComponent(ip)}" class="text-decoration-none">${safe}</a>`;
    };

    const renderCard = (attack, isNew = false) => {
        const tone = levelTone(attack.level);
        const rule = escapeHtml(attack.middleware_label || attack.middleware || '');
        const article = document.createElement('article');
        article.className = `firewall-attack-item firewall-attack-${tone}${isNew ? ' firewall-live-row-new' : ''}`;
        article.dataset.logId = String(attack.id);
        article.dataset.ip = attack.ip || '';
        article.innerHTML = `
            <div class="firewall-attack-accent" aria-hidden="true"></div>
            <div class="firewall-attack-body">
                <div class="firewall-attack-ip">${ipHtml(attack.ip)}</div>
                <div class="firewall-attack-rule text-truncate" title="${rule}">
                    ${attack.channel ? `<span class="firewall-channel-chip firewall-channel-${escapeHtml(attack.channel)}">${escapeHtml(String(attack.channel).toUpperCase())}</span>` : ''}
                    ${rule}
                </div>
                <div class="firewall-attack-meta text-truncate" title="${escapeHtml(attack.url || '')}">
                    <span>${escapeHtml(attack.created_human || lfText.justNow)}</span>
                    <span class="firewall-attack-sep">·</span>
                    <span>${escapeHtml(truncate(attack.url, 40))}</span>
                </div>
                <div class="firewall-attack-actions">
                    <span class="firewall-level-chip firewall-level-${tone}">${escapeHtml(lfText.levels[tone] || tone)}</span>
                    ${actionHtml(attack)}
                </div>
            </div>
        `;
        return article;
    };

    const markBlocked = (ip) => {
        if (! liveBody || ! ip) {
            return;
        }
        const selector = typeof CSS !== 'undefined' && CSS.escape
            ? `article[data-ip="${CSS.escape(ip)}"]`
            : `article[data-ip="${ip.replace(/"/g, '\\"')}"]`;

        liveBody.querySelectorAll(selector).forEach((card) => {
            const actions = card.querySelector('.firewall-attack-actions');
            if (! actions) {
                return;
            }
            actions.querySelector('.firewall-quick-block')?.remove();
            if (! actions.querySelector('.firewall-blocked-chip')) {
                actions.insertAdjacentHTML('beforeend', '<span class="firewall-blocked-chip"><i class="ph ph-check-circle me-1"></i> ' + escapeHtml(lfText.blocked) + '</span>');
            }
        });
    };

    const prependAttacks = (attacks) => {
        if (! liveBody || ! Array.isArray(attacks) || attacks.length === 0) {
            return;
        }

        liveBody.querySelector('.firewall-live-empty')?.remove();

        const existing = new Set(
            Array.from(liveBody.querySelectorAll('article[data-log-id]')).map((card) => card.dataset.logId)
        );

        attacks.slice().reverse().forEach((attack) => {
            if (existing.has(String(attack.id))) {
                return;
            }
            liveBody.prepend(renderCard(attack, true));
            existing.add(String(attack.id));
            latestLogId = Math.max(latestLogId, Number(attack.id) || 0);
        });

        while (liveBody.querySelectorAll('article[data-log-id]').length > 12) {
            liveBody.querySelector('article[data-log-id]:last-child')?.remove();
        }
    };

    const pollLive = async () => {
        if (! liveBody) {
            return;
        }

        try {
            const response = await fetch(`${liveUrl}?after_id=${encodeURIComponent(latestLogId)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (! response.ok) {
                throw new Error(lfText.pollFailed);
            }
            const payload = await response.json();
            prependAttacks(payload.attacks || []);
            if (typeof payload.latest_id === 'number') {
                latestLogId = Math.max(latestLogId, payload.latest_id);
            }
            if (typeof payload.hour_count === 'number') {
                const hourLabel = toLocaleDigits(payload.hour_count);
                document.getElementById('firewall-hour-count') && (document.getElementById('firewall-hour-count').textContent = hourLabel);
                document.getElementById('firewall-live-pressure') && (document.getElementById('firewall-live-pressure').textContent = hourLabel);
                document.getElementById('firewall-live-feed-hour') && (document.getElementById('firewall-live-feed-hour').textContent = hourLabel);
            }
            if (liveStatus) {
                liveStatus.innerHTML = '<i class="ph ph-check me-1"></i>' + escapeHtml(lfText.updatedJustNow);
            }
        } catch (error) {
            if (liveStatus) {
                liveStatus.innerHTML = '<i class="ph ph-warning me-1"></i>' + escapeHtml(lfText.reconnect);
            }
        }
    };

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.firewall-quick-block');
        if (! button) {
            return;
        }

        event.preventDefault();
        const ip = button.dataset.ip;
        if (! ip || button.dataset.loading === '1') {
            return;
        }

        button.dataset.loading = '1';
        button.disabled = true;
        const original = button.innerHTML;
        button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';

        try {
            const response = await fetch(quickBlockUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    ip,
                    hours: 24,
                    reason: 'Quick block from firewall dashboard',
                }),
            });

            const payload = await response.json().catch(() => ({}));
            if (! response.ok || ! payload.success) {
                throw new Error(payload.message || lfText.blockFailed);
            }

            markBlocked(ip);
            if (window.toastr) {
                toastr.success(payload.message || lfText.blockedIp.replace(':ip', ip));
            }
        } catch (error) {
            button.disabled = false;
            button.dataset.loading = '0';
            button.innerHTML = original;
            if (window.toastr) {
                toastr.error(error.message || lfText.quickBlockFailed);
            } else {
                alert(error.message || lfText.quickBlockFailed);
            }
        }
    });

    if (liveBody) {
        setInterval(pollLive, 10000);
        document.addEventListener('visibilitychange', () => {
            if (! document.hidden) {
                pollLive();
            }
        });
    }

    window.larafireLoadEcharts(function () {

    const trend = @json($trendChart);
    const rules = @json($ruleChart);
    const ips = @json($ipChart);
    const levels = @json($levelChart);
    const hours = @json($hourChart);
    const countries = @json($countryChart);
    const noCountryData = @json(larafire_t('No country data yet.'));
    // Charts with nothing to show say so instead of an empty frame.
    const emptyGraphic = (text) => ({
        type: 'text', left: 'center', top: 'middle',
        style: { text, fill: '#94a3b8', fontSize: 13 },
    });

    const tooltipDark = {
        backgroundColor: 'rgba(15, 23, 42, 0.92)',
        borderColor: 'transparent',
        textStyle: { color: '#f8fafc', fontSize: 13 },
        padding: [10, 14],
    };

    const trendEl = document.getElementById('firewall-trend-chart');
    if (trendEl) {
        const trendChart = echarts.init(trendEl);
        trendChart.setOption({
            tooltip: {
                ...tooltipDark,
                trigger: 'axis',
                valueFormatter: (v) => toLocaleDigits(v),
            },
            grid: { left: '2%', right: '3%', bottom: '4%', top: '12%', containLabel: true },
            xAxis: {
                type: 'category',
                boundaryGap: false,
                data: trend.labels,
                axisTick: { show: false },
                axisLine: { lineStyle: { color: '#e2e8f0' } },
                axisLabel: { color: '#64748b', fontSize: 11 },
            },
            yAxis: {
                type: 'value',
                minInterval: 1,
                axisLabel: { color: '#64748b', fontSize: 11, formatter: (v) => toLocaleDigits(v) },
                splitLine: { lineStyle: { color: '#f1f5f9', type: 'dashed' } },
            },
            series: [{
                name: 'Attacks',
                type: 'line',
                smooth: true,
                symbol: 'circle',
                symbolSize: 7,
                lineStyle: { width: 3, color: '#0369a1' },
                itemStyle: { color: '#0ea5e9' },
                areaStyle: {
                    color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                        { offset: 0, color: 'rgba(14,165,233,0.35)' },
                        { offset: 1, color: 'rgba(14,165,233,0.02)' },
                    ]),
                },
                data: trend.values,
                animationDuration: 700,
            }],
        });
        window.addEventListener('resize', () => trendChart.resize());
    }

    const levelEl = document.getElementById('firewall-level-chart');
    if (levelEl) {
        const levelChart = echarts.init(levelEl);
        const levelColors = ['#dc2626', '#f59e0b', '#64748b'];
        levelChart.setOption({
            tooltip: {
                ...tooltipDark,
                trigger: 'item',
                formatter: (p) => `${p.name}: ${toLocaleDigits(p.value)} (${p.percent}%)`,
            },
            legend: { bottom: 0, textStyle: { color: '#64748b', fontSize: 12 } },
            series: [{
                type: 'pie',
                radius: ['48%', '72%'],
                center: ['50%', '44%'],
                avoidLabelOverlap: true,
                itemStyle: { borderRadius: 6, borderColor: '#fff', borderWidth: 2 },
                label: { show: false },
                data: levels.labels.map((name, i) => ({
                    name,
                    value: levels.values[i],
                    itemStyle: { color: levelColors[i] },
                })),
                animationDuration: 700,
            }],
        });
        window.addEventListener('resize', () => levelChart.resize());
    }

    const ruleEl = document.getElementById('firewall-rule-chart');
    if (ruleEl) {
        const ruleChart = echarts.init(ruleEl);
        const palette = ['#0369a1', '#0ea5e9', '#22c55e', '#f59e0b', '#ef4444', '#8b5cf6', '#14b8a6', '#f97316', '#64748b', '#ec4899'];
        ruleChart.setOption({
            tooltip: {
                ...tooltipDark,
                trigger: 'item',
                formatter: (p) => `${p.name}<br/>${toLocaleDigits(p.value)} (${p.percent}%)`,
            },
            legend: { type: 'scroll', bottom: 0, textStyle: { color: '#64748b', fontSize: 11 } },
            series: [{
                type: 'pie',
                radius: ['40%', '68%'],
                center: ['50%', '42%'],
                itemStyle: { borderRadius: 5, borderColor: '#fff', borderWidth: 2 },
                label: { show: false },
                data: rules.map((row, i) => ({
                    ...row,
                    itemStyle: { color: palette[i % palette.length] },
                })),
                animationDuration: 700,
            }],
        });
        window.addEventListener('resize', () => ruleChart.resize());
    }

    const countryBarEl = document.getElementById('firewall-country-bar-chart');
    if (countryBarEl) {
        const countryBarChart = echarts.init(countryBarEl);
        const bar = countries.bar;
        countryBarChart.setOption({
            graphic: bar.values.length ? [] : [emptyGraphic(noCountryData)],
            tooltip: {
                ...tooltipDark,
                trigger: 'axis',
                axisPointer: { type: 'shadow', shadowStyle: { color: 'rgba(15,118,110,0.08)' } },
                valueFormatter: (v) => toLocaleDigits(v),
            },
            grid: { left: '2%', right: '4%', bottom: '2%', top: '6%', containLabel: true },
            xAxis: {
                type: 'value',
                show: bar.values.length > 0,
                minInterval: 1,
                axisLabel: { color: '#64748b', fontSize: 11, formatter: (v) => toLocaleDigits(v) },
                splitLine: { lineStyle: { color: '#f1f5f9', type: 'dashed' } },
            },
            yAxis: {
                type: 'category',
                show: bar.values.length > 0,
                data: bar.labels.map((name, i) => name + ' (' + bar.codes[i] + ')').reverse(),
                axisTick: { show: false },
                axisLine: { show: false },
                axisLabel: { color: '#475569', fontSize: 11, width: 150, overflow: 'truncate' },
            },
            series: [{
                type: 'bar',
                barWidth: '58%',
                data: bar.values.slice().reverse().map((value) => ({
                    value,
                    itemStyle: {
                        borderRadius: [0, 8, 8, 0],
                        color: new echarts.graphic.LinearGradient(0, 0, 1, 0, [
                            { offset: 0, color: '#0f766e' },
                            { offset: 1, color: '#5eead4' },
                        ]),
                    },
                })),
                animationDuration: 700,
            }],
        });
        window.addEventListener('resize', () => countryBarChart.resize());
    }

    const countryPieEl = document.getElementById('firewall-country-pie-chart');
    if (countryPieEl) {
        const countryPieChart = echarts.init(countryPieEl);
        const piePalette = ['#0f766e', '#14b8a6', '#6366f1', '#f59e0b', '#ef4444', '#8b5cf6', '#0ea5e9', '#94a3b8'];
        countryPieChart.setOption({
            graphic: countries.pie.length ? [] : [emptyGraphic(noCountryData)],
            tooltip: {
                ...tooltipDark,
                trigger: 'item',
                formatter: (p) => `${p.name}<br/>${toLocaleDigits(p.value)} (${p.percent}%)`,
            },
            legend: { type: 'scroll', bottom: 0, textStyle: { color: '#64748b', fontSize: 11 } },
            series: [{
                type: 'pie',
                radius: ['40%', '68%'],
                center: ['50%', '42%'],
                itemStyle: { borderRadius: 5, borderColor: '#fff', borderWidth: 2 },
                label: { show: false },
                data: countries.pie.map((row, i) => ({
                    ...row,
                    itemStyle: { color: piePalette[i % piePalette.length] },
                })),
                animationDuration: 700,
            }],
        });
        window.addEventListener('resize', () => countryPieChart.resize());
    }

    const ipEl = document.getElementById('firewall-ip-chart');
    if (ipEl) {
        const ipChart = echarts.init(ipEl);
        ipChart.setOption({
            tooltip: {
                ...tooltipDark,
                trigger: 'axis',
                axisPointer: { type: 'shadow', shadowStyle: { color: 'rgba(3,105,161,0.08)' } },
                valueFormatter: (v) => toLocaleDigits(v),
            },
            grid: { left: '2%', right: '4%', bottom: '2%', top: '6%', containLabel: true },
            xAxis: {
                type: 'value',
                minInterval: 1,
                axisLabel: { color: '#64748b', fontSize: 11, formatter: (v) => toLocaleDigits(v) },
                splitLine: { lineStyle: { color: '#f1f5f9', type: 'dashed' } },
            },
            yAxis: {
                type: 'category',
                data: ips.labels.slice().reverse(),
                axisTick: { show: false },
                axisLine: { show: false },
                axisLabel: { color: '#475569', fontSize: 11, fontFamily: 'ui-monospace, monospace' },
            },
            series: [{
                type: 'bar',
                barWidth: '58%',
                data: ips.values.slice().reverse().map((value) => ({
                    value,
                    itemStyle: {
                        borderRadius: [0, 8, 8, 0],
                        color: new echarts.graphic.LinearGradient(0, 0, 1, 0, [
                            { offset: 0, color: '#0369a1' },
                            { offset: 1, color: '#7dd3fc' },
                        ]),
                    },
                })),
                animationDuration: 700,
            }],
        });
        window.addEventListener('resize', () => ipChart.resize());
    }

    const hourEl = document.getElementById('firewall-hour-chart');
    if (hourEl) {
        const hourChart = echarts.init(hourEl);
        hourChart.setOption({
            tooltip: {
                ...tooltipDark,
                trigger: 'axis',
                axisPointer: { type: 'shadow' },
                valueFormatter: (v) => toLocaleDigits(v),
            },
            grid: { left: '2%', right: '2%', bottom: '4%', top: '10%', containLabel: true },
            xAxis: {
                type: 'category',
                data: hours.labels,
                axisTick: { show: false },
                axisLine: { lineStyle: { color: '#e2e8f0' } },
                axisLabel: { color: '#64748b', fontSize: 10, interval: 45 },
            },
            yAxis: {
                type: 'value',
                minInterval: 1,
                axisLabel: { color: '#64748b', fontSize: 11, formatter: (v) => toLocaleDigits(v) },
                splitLine: { lineStyle: { color: '#f1f5f9', type: 'dashed' } },
            },
            series: [{
                type: 'bar',
                barWidth: '55%',
                data: hours.values.map((value) => ({
                    value,
                    itemStyle: {
                        borderRadius: [6, 6, 0, 0],
                        color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                            { offset: 0, color: '#38bdf8' },
                            { offset: 1, color: '#0369a1' },
                        ]),
                    },
                })),
                animationDuration: 700,
            }],
        });
        window.addEventListener('resize', () => hourChart.resize());
    }
    });
});
</script>
@endpush
