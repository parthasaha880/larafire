@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ __('firewall::menu.firewall_dashboard') }}</span>
@endsection

@section('content')
@php
    $protectionPct = $stats['active_rules'] > 0
        ? min(100, (int) round(($stats['active_rules'] / max(1, count($ruleLabels))) * 100))
        : 0;

    $healthBarClass = match ($health['status']) {
        'critical' => 'bg-danger',
        'warn' => 'bg-warning',
        default => 'bg-success',
    };
    $healthBadgeClass = match ($health['status']) {
        'critical' => 'bg-danger',
        'warn' => 'bg-warning text-dark',
        default => 'bg-success',
    };
@endphp

<x-page-header
    title="Firewall Overview"
    subtitle="Live WAF posture, attack trends, and blocked traffic"
    icon="ph ph-shield-checkered">
    <x-slot name="actions">
        <div class="d-flex flex-wrap gap-2">
            @can('View Firewall Logs')
                <a href="{{ route('admin.firewall.logs.index') }}" class="btn btn-sm btn-light border">
                    <i class="{{ larafire_icon('ph-list-bullets') }} me-1"></i> Attack Logs
                </a>
            @endcan
            @can('View Firewall IPs')
                <a href="{{ route('admin.firewall.ips.index') }}" class="btn btn-sm btn-light border">
                    <i class="{{ larafire_icon('ph-globe-hemisphere-west') }} me-1"></i> IP Lists
                </a>
            @endcan
            @can('Edit Firewall Settings')
                <a href="{{ route('admin.firewall.settings.index') }}" class="btn btn-sm btn-primary">
                    <i class="{{ larafire_icon('ph-gear') }} me-1"></i> Settings
                </a>
            @endcan
        </div>
    </x-slot>
</x-page-header>

<div class="{{ larafire_grid() }} mb-4">
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            label="WAF Status"
            :value="$stats['enabled'] ? 'On' : 'Off'"
            icon="ph-shield-check"
            :color="$stats['enabled'] ? 'success' : 'danger'"
            caption="Master protection switch" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            label="Attacks Today"
            :value="locale_number($stats['logs_today'])"
            icon="ph-warning-octagon"
            color="danger"
            :caption="locale_number($stats['logs_hour']).' last hour'" />
        <span id="firewall-hour-count" class="visually-hidden">{{ locale_number($stats['logs_hour']) }}</span>
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            label="Blocked IPs"
            :value="locale_number($stats['blacklist'])"
            icon="ph-prohibit"
            color="warning"
            :caption="locale_number($stats['whitelist']).' whitelisted'" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            label="Active Rules"
            :value="locale_number($stats['active_rules'])"
            icon="ph-sliders-horizontal"
            color="info"
            caption="Detection middleware" />
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <div class="card-title mb-1 h6">Firewall Health</div>
                <div class="text-muted small">Posture score and configuration checks</div>
            </div>
            <span class="badge {{ $healthBadgeClass }}">{{ $health['label'] }}</span>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-4 align-items-center mb-4">
            <div class="col-md-4 col-lg-3">
                <div class="d-flex align-items-baseline gap-2 mb-2">
                    <span class="display-6 fw-bold mb-0">{{ locale_number($health['score']) }}</span>
                    <span class="text-muted">/ 100</span>
                </div>
                <div class="progress mb-2" style="height: 8px;">
                    <div class="progress-bar {{ $healthBarClass }}" role="progressbar"
                        style="width: {{ max(0, min(100, (int) $health['score'])) }}%;"
                        aria-valuenow="{{ (int) $health['score'] }}" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
                <div class="small text-muted">
                    <span class="fw-semibold text-body">{{ locale_number($health['coverage']) }}%</span> rule coverage
                    <span class="mx-1">·</span>
                    <span class="fw-semibold text-body" id="firewall-live-pressure">{{ locale_number($stats['logs_hour']) }}</span>/hr
                </div>
            </div>
            <div class="col-md-8 col-lg-9">
                <div class="{{ larafire_grid() }}">
                    @foreach ($health['checks'] as $check)
                        @php
                            $checkBadge = match ($check['status']) {
                                'critical' => 'bg-danger',
                                'warn' => 'bg-warning text-dark',
                                default => 'bg-success',
                            };
                            $checkIcon = match ($check['status']) {
                                'critical' => 'ph-x-circle',
                                'warn' => 'ph-warning-circle',
                                default => 'ph-check-circle',
                            };
                        @endphp
                        <div class="{{ larafire_col(6, 3) }}">
                            <div class="card h-100">
                                <div class="card-body py-3">
                                    <div class="d-flex align-items-start justify-content-between gap-2 mb-1">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <i class="{{ larafire_icon($checkIcon) }} flex-shrink-0"></i>
                                            <span class="fw-semibold small">{{ $check['label'] }}</span>
                                        </div>
                                        <span class="badge {{ $checkBadge }} flex-shrink-0">{{ ucfirst($check['status'] === 'warn' ? 'warn' : ($check['status'] === 'critical' ? 'critical' : 'ok')) }}</span>
                                    </div>
                                    <p class="small text-muted mb-0">{{ $check['detail'] }}</p>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        <p class="small text-muted mb-0">
            {{ locale_number($stats['logs_week']) }} attacks in the last 7 days ·
            {{ locale_number($stats['high_today']) }} high-severity today ·
            {{ $protectionPct }}% rules enabled
        </p>
    </div>
</div>

<div class="{{ larafire_grid() }} mb-4">
    <div class="{{ larafire_col(8) }}">
        <div class="card h-100">
            <div class="card-header">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="card-title mb-0 h6 d-flex align-items-center gap-2">
                        @if (larafire_ui()->usesHostChrome())
                            <span class="fd-icon-tile fd-icon-tile-sm"><i class="{{ larafire_icon('ph-chart-line-up') }}"></i></span>
                        @else
                            <span class="rounded d-inline-flex align-items-center justify-content-center text-primary bg-primary bg-opacity-10" style="width:2rem;height:2rem;"><i class="{{ larafire_icon('ph-chart-line-up') }}"></i></span>
                        @endif
                        Attack trend
                    </div>
                    <span class="badge bg-light text-muted border">14-day</span>
                </div>
                <div class="text-muted small mb-0 mt-1">Blocked requests over the last 14 days</div>
            </div>
            <div class="card-body">
                <div id="firewall-trend-chart" style="height: 300px;"></div>
            </div>
        </div>
    </div>
    <div class="{{ larafire_col(4) }}">
        <div class="card h-100">
            <div class="card-header">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="card-title mb-0 h6 d-flex align-items-center gap-2">
                        @if (larafire_ui()->usesHostChrome())
                            <span class="fd-icon-tile fd-icon-tile-sm"><i class="{{ larafire_icon('ph-chart-pie-slice') }}"></i></span>
                        @else
                            <span class="rounded d-inline-flex align-items-center justify-content-center text-danger bg-danger bg-opacity-10" style="width:2rem;height:2rem;"><i class="{{ larafire_icon('ph-chart-pie-slice') }}"></i></span>
                        @endif
                        By severity
                    </div>
                    <span class="badge bg-light text-muted border">Levels</span>
                </div>
                <div class="text-muted small mb-0 mt-1">Threat level mix</div>
            </div>
            <div class="card-body">
                <div id="firewall-level-chart" style="height: 300px;"></div>
            </div>
        </div>
    </div>
</div>

<div class="{{ larafire_grid() }} mb-4">
    <div class="{{ larafire_col(5) }}">
        <div class="card h-100">
            <div class="card-header">
                <div class="card-title mb-0 h6 d-flex align-items-center gap-2">
                    @if (larafire_ui()->usesHostChrome())
                        <span class="fd-icon-tile fd-icon-tile-sm"><i class="{{ larafire_icon('ph-target') }}"></i></span>
                    @else
                        <span class="rounded d-inline-flex align-items-center justify-content-center text-primary bg-primary bg-opacity-10" style="width:2rem;height:2rem;"><i class="{{ larafire_icon('ph-target') }}"></i></span>
                    @endif
                    Attacks by rule
                </div>
                <div class="text-muted small mb-0 mt-1">Which WAF rules fire most</div>
            </div>
            <div class="card-body">
                <div id="firewall-rule-chart" style="height: 320px;"></div>
            </div>
        </div>
    </div>
    <div class="{{ larafire_col(7) }}">
        <div class="card h-100">
            <div class="card-header">
                <div class="card-title mb-0 h6 d-flex align-items-center gap-2">
                    @if (larafire_ui()->usesHostChrome())
                        <span class="fd-icon-tile fd-icon-tile-sm"><i class="{{ larafire_icon('ph-globe') }}"></i></span>
                    @else
                        <span class="rounded d-inline-flex align-items-center justify-content-center text-warning bg-warning bg-opacity-10" style="width:2rem;height:2rem;"><i class="{{ larafire_icon('ph-globe') }}"></i></span>
                    @endif
                    Top attacking IPs
                </div>
                <div class="text-muted small mb-0 mt-1">Highest hit volume sources</div>
            </div>
            <div class="card-body">
                <div id="firewall-ip-chart" style="height: 320px;"></div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">
        <div class="card-title mb-0 h6 d-flex align-items-center gap-2">
            @if (larafire_ui()->usesHostChrome())
                <span class="fd-icon-tile fd-icon-tile-sm"><i class="{{ larafire_icon('ph-clock-afternoon') }}"></i></span>
            @else
                <span class="rounded d-inline-flex align-items-center justify-content-center text-primary bg-primary bg-opacity-10" style="width:2rem;height:2rem;"><i class="{{ larafire_icon('ph-clock-afternoon') }}"></i></span>
            @endif
            Hourly attack pattern
        </div>
        <div class="text-muted small mb-0 mt-1">Distribution by hour of day (last 7 days)</div>
    </div>
    <div class="card-body">
        <div id="firewall-hour-chart" style="height: 240px;"></div>
    </div>
</div>

<div class="{{ larafire_grid() }}">
    <div class="{{ larafire_col(8) }}">
        <div class="card h-100">
            <div class="card-header">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <div class="card-title mb-0 h6 d-flex align-items-center gap-2">
                            @if (larafire_ui()->usesHostChrome())
                                <span class="fd-icon-tile fd-icon-tile-sm"><i class="{{ larafire_icon('ph-broadcast') }}"></i></span>
                            @else
                                <span class="rounded d-inline-flex align-items-center justify-content-center text-danger bg-danger bg-opacity-10" style="width:2rem;height:2rem;"><i class="{{ larafire_icon('ph-broadcast') }}"></i></span>
                            @endif
                            Live attacks
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Live</span>
                        </div>
                        <div class="text-muted small mb-0 mt-1">
                            Auto-refresh · <strong id="firewall-live-feed-hour">{{ locale_number($stats['logs_hour']) }}</strong>/hr
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge bg-light text-muted border" id="firewall-live-status">
                            <i class="{{ larafire_icon('ph-arrows-clockwise') }} me-1"></i> Watching…
                        </span>
                        @can('View Firewall Logs')
                            <a href="{{ route('admin.firewall.logs.index') }}" class="btn btn-sm btn-light border">View all</a>
                        @endcan
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height: 520px;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="ps-3">IP</th>
                                <th>Rule</th>
                                <th>Time / URL</th>
                                <th class="text-end pe-3">Level / Action</th>
                            </tr>
                        </thead>
                        <tbody id="firewall-live-body">
                            @forelse ($recentLogs as $log)
                                @php
                                    $level = strtolower((string) $log->level);
                                    $levelTone = match ($level) {
                                        'high' => 'high',
                                        'low' => 'low',
                                        default => 'medium',
                                    };
                                    $levelBadge = match ($levelTone) {
                                        'high' => 'bg-danger',
                                        'low' => 'bg-secondary',
                                        default => 'bg-warning text-dark',
                                    };
                                    $isBlocked = ! empty($blockedIps[$log->ip] ?? false);
                                    $ruleLabel = $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware);
                                @endphp
                                <tr data-log-id="{{ $log->id }}" data-ip="{{ $log->ip }}">
                                    <td class="ps-3 font-monospace small fw-semibold">
                                        @can('View Firewall Logs')
                                            <a href="{{ route('admin.firewall.logs.index', ['ip' => $log->ip]) }}" class="text-decoration-none">{{ $log->ip }}</a>
                                        @else
                                            {{ $log->ip }}
                                        @endcan
                                    </td>
                                    <td class="small">
                                        @if ($log->channel)
                                            <span class="badge bg-secondary-subtle text-secondary border me-1">{{ strtoupper($log->channel) }}</span>
                                        @endif
                                        <span class="text-truncate d-inline-block" style="max-width: 12rem;" title="{{ $ruleLabel }}">{{ $ruleLabel }}</span>
                                    </td>
                                    <td class="small text-muted">
                                        <span>{{ $log->created_at?->diffForHumans() }}</span>
                                        <span class="mx-1">·</span>
                                        <span title="{{ $log->url }}"><x-truncated-text :text="$log->url" :limit="40" /></span>
                                    </td>
                                    <td class="text-end pe-3 firewall-attack-actions">
                                        <span class="badge {{ $levelBadge }}">{{ ucfirst($levelTone) }}</span>
                                        @if ($isBlocked)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle ms-1">Blocked</span>
                                        @elseif (auth()->user()?->can('Create Firewall IP'))
                                            <button type="button"
                                                class="btn btn-sm btn-outline-danger firewall-quick-block ms-1"
                                                data-ip="{{ $log->ip }}"
                                                title="Blacklist this IP for 24 hours">
                                                Block
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr class="firewall-live-empty">
                                    <td colspan="4" class="text-center text-muted py-4">
                                        <div class="fw-semibold text-body mb-1">All quiet</div>
                                        <div class="small">No attacks logged yet.</div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="{{ larafire_col(4) }}">
        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title mb-0 h6">Top attacking IPs</div>
                <div class="text-muted small mb-0">Highest hit volume</div>
            </div>
            <div class="card-body">
                @forelse ($topIps as $index => $row)
                    @php
                        $maxTop = max(1, (int) $topIps->max('hits'));
                        $topPct = (int) round(((int) $row->hits / $maxTop) * 100);
                    @endphp
                    <div class="mb-3">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <span class="badge bg-light text-muted border">{{ locale_number($index + 1) }}</span>
                                <span class="font-monospace small text-truncate">{{ $row->ip }}</span>
                            </div>
                            <span class="badge bg-danger">{{ locale_number($row->hits) }}</span>
                        </div>
                        <div class="progress" style="height: 4px;">
                            <div class="progress-bar bg-danger" style="width: {{ $topPct }}%;"></div>
                        </div>
                    </div>
                @empty
                    <div class="text-muted small">No data</div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-title mb-0 h6">By rule</div>
                <div class="text-muted small mb-0">Detection volume</div>
            </div>
            <div class="card-body">
                @forelse ($byMiddleware as $row)
                    @php
                        $maxHits = max(1, (int) $byMiddleware->max('hits'));
                        $pct = (int) round(((int) $row->hits / $maxHits) * 100);
                    @endphp
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="small text-truncate">{{ $ruleLabels[$row->middleware] ?? strtoupper((string) $row->middleware) }}</span>
                            <span class="badge bg-primary">{{ locale_number($row->hits) }}</span>
                        </div>
                        <div class="progress" style="height: 4px;">
                            <div class="progress-bar bg-primary" style="width: {{ $pct }}%;"></div>
                        </div>
                    </div>
                @empty
                    <div class="text-muted small">No data</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/vendor/visualization/echarts/echarts.min.js') }}"></script>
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
    const canQuickBlock = @json(auth()->user()?->can('Create Firewall IP') ?? false);
    const canViewLogs = @json(auth()->user()?->can('View Firewall Logs') ?? false);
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

    const levelBadgeClass = (tone) => {
        if (tone === 'high') return 'bg-danger';
        if (tone === 'low') return 'bg-secondary';
        return 'bg-warning text-dark';
    };

    const actionHtml = (attack) => {
        if (attack.is_blocked) {
            return '<span class="badge bg-success-subtle text-success border border-success-subtle ms-1">Blocked</span>';
        }
        if (! canQuickBlock || ! attack.ip) {
            return '';
        }
        return `<button type="button" class="btn btn-sm btn-outline-danger firewall-quick-block ms-1" data-ip="${escapeHtml(attack.ip)}" title="Blacklist this IP for 24 hours">Block</button>`;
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
        const channelBadge = attack.channel
            ? `<span class="badge bg-secondary-subtle text-secondary border me-1">${escapeHtml(String(attack.channel).toUpperCase())}</span>`
            : '';
        const tr = document.createElement('tr');
        tr.dataset.logId = String(attack.id);
        tr.dataset.ip = attack.ip || '';
        if (isNew) {
            tr.classList.add('table-warning');
            setTimeout(() => tr.classList.remove('table-warning'), 700);
        }
        tr.innerHTML = `
            <td class="ps-3 font-monospace small fw-semibold">${ipHtml(attack.ip)}</td>
            <td class="small">
                ${channelBadge}
                <span class="text-truncate d-inline-block" style="max-width:12rem;" title="${rule}">${rule}</span>
            </td>
            <td class="small text-muted">
                <span>${escapeHtml(attack.created_human || 'just now')}</span>
                <span class="mx-1">·</span>
                <span title="${escapeHtml(attack.url || '')}">${escapeHtml(truncate(attack.url, 40))}</span>
            </td>
            <td class="text-end pe-3 firewall-attack-actions">
                <span class="badge ${levelBadgeClass(tone)}">${tone.charAt(0).toUpperCase()}${tone.slice(1)}</span>
                ${actionHtml(attack)}
            </td>
        `;
        return tr;
    };

    const markBlocked = (ip) => {
        if (! liveBody || ! ip) {
            return;
        }
        const selector = typeof CSS !== 'undefined' && CSS.escape
            ? `tr[data-ip="${CSS.escape(ip)}"]`
            : `tr[data-ip="${ip.replace(/"/g, '\\"')}"]`;

        liveBody.querySelectorAll(selector).forEach((row) => {
            const actions = row.querySelector('.firewall-attack-actions');
            if (! actions) {
                return;
            }
            actions.querySelector('.firewall-quick-block')?.remove();
            if (! actions.querySelector('.badge.bg-success-subtle')) {
                actions.insertAdjacentHTML('beforeend', '<span class="badge bg-success-subtle text-success border border-success-subtle ms-1">Blocked</span>');
            }
        });
    };

    const prependAttacks = (attacks) => {
        if (! liveBody || ! Array.isArray(attacks) || attacks.length === 0) {
            return;
        }

        liveBody.querySelector('.firewall-live-empty')?.remove();

        const existing = new Set(
            Array.from(liveBody.querySelectorAll('tr[data-log-id]')).map((row) => row.dataset.logId)
        );

        attacks.slice().reverse().forEach((attack) => {
            if (existing.has(String(attack.id))) {
                return;
            }
            liveBody.prepend(renderCard(attack, true));
            existing.add(String(attack.id));
            latestLogId = Math.max(latestLogId, Number(attack.id) || 0);
        });

        while (liveBody.querySelectorAll('tr[data-log-id]').length > 12) {
            liveBody.querySelector('tr[data-log-id]:last-child')?.remove();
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
                throw new Error('Live poll failed');
            }
            const payload = await response.json();
            prependAttacks(payload.attacks || []);
            if (typeof payload.latest_id === 'number') {
                latestLogId = Math.max(latestLogId, payload.latest_id);
            }
            if (typeof payload.hour_count === 'number') {
                const hourLabel = toLocaleDigits(payload.hour_count);
                const hourCountEl = document.getElementById('firewall-hour-count');
                if (hourCountEl) {
                    hourCountEl.textContent = hourLabel;
                }
                const pressureEl = document.getElementById('firewall-live-pressure');
                if (pressureEl) {
                    pressureEl.textContent = hourLabel;
                }
                const feedHourEl = document.getElementById('firewall-live-feed-hour');
                if (feedHourEl) {
                    feedHourEl.textContent = hourLabel;
                }
            }
            if (liveStatus) {
                liveStatus.innerHTML = '<i class="ph ph-check me-1"></i>Updated just now';
            }
        } catch (error) {
            if (liveStatus) {
                liveStatus.innerHTML = '<i class="ph ph-warning me-1"></i>Reconnect…';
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
                throw new Error(payload.message || 'Could not block IP');
            }

            markBlocked(ip);
            if (window.toastr) {
                toastr.success(payload.message || `Blocked ${ip}`);
            }
        } catch (error) {
            button.disabled = false;
            button.dataset.loading = '0';
            button.innerHTML = original;
            if (window.toastr) {
                toastr.error(error.message || 'Quick block failed');
            } else {
                alert(error.message || 'Quick block failed');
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

    if (typeof echarts === 'undefined') {
        return;
    }

    const trend = @json($trendChart);
    const rules = @json($ruleChart);
    const ips = @json($ipChart);
    const levels = @json($levelChart);
    const hours = @json($hourChart);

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
</script>
@endpush