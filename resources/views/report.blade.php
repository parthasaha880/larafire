@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ larafire_t('Report') }}</span>
@endsection

@section('content')
@php
    $totals = $report['totals'];
@endphp

<div class="lf-report-header d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <div class="d-flex align-items-center gap-3 min-w-0">
        @if ($lfLogo = larafire_logo_src())
            <img src="{{ $lfLogo }}" alt="{{ larafire_t('LaraFire') }}" class="lf-report-logo flex-shrink-0" width="200" height="66">
        @endif
        <div class="min-w-0">
            <h5 class="mb-0 fw-bold lh-sm">{{ larafire_t('Firewall Report') }}</h5>
            <div class="text-muted fs-xs mt-1">{{ larafire_t('Security summary for the selected period') }}</div>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.firewall.settings.index') }}" class="btn btn-sm btn-light">
            <i class="{{ larafire_icon('ph-gear') }}"></i> {{ larafire_t('Settings') }}
        </a>
        <a href="{{ \Larafire\Http\Controllers\FirewallReportController::signedUrl('admin.firewall.report.print', $report['period_days']) }}" target="_blank" class="btn btn-sm btn-light">
            <i class="{{ larafire_icon('ph-printer') }}"></i> {{ larafire_t('Print') }}
        </a>
        <a href="{{ \Larafire\Http\Controllers\FirewallReportController::signedUrl('admin.firewall.report.pdf', $report['period_days']) }}" class="btn btn-sm btn-light">
            <i class="{{ larafire_icon('ph-file-pdf') }}"></i> {{ larafire_t('PDF') }}
        </a>
        @can('Edit Firewall Settings')
            <button type="button"
                class="btn btn-sm btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#firewall-send-report-modal"
                @disabled($recipients === [])>
                <i class="{{ larafire_icon('ph-paper-plane-tilt') }}"></i> {{ larafire_t('Send now') }}
            </button>
        @endcan
    </div>
</div>
<style>
    .lf-report-logo { height: 44px; width: auto; }
    .lf-report-header h5 { font-size: 1.15rem; }
    @media (max-width: 575.98px) { .lf-report-logo { height: 34px; } }
</style>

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

<div class="card mb-3">
    <div class="card-body py-3">
        <div class="d-flex flex flex-wrap align-items-end items-end gap-2 justify-content-between justify-between">
            <form method="GET" action="{{ route('admin.firewall.report.show') }}"
                  class="d-inline-flex inline-flex flex-row flex-wrap align-items-end items-end gap-2">
                <div style="width: 7.5rem;">
                    {!! \Larafire\Support\Form::label('days', larafire_t('Period (days)'), ['class' => 'form-label fs-sm mb-1']) !!}
                    {!! \Larafire\Support\Form::number('days', $report['period_days'], ['class' => 'form-control form-control-sm', 'min' => 1, 'max' => 90, 'style' => 'width:100%;']) !!}
                </div>
                <button type="submit" class="btn btn-sm btn-light border">{{ larafire_t('Refresh') }}</button>
            </form>
            <div class="ms-auto ml-auto fs-xs text-muted">
                {{ $report['from']->format('M j, Y') }} – {{ $report['to']->format('M j, Y') }}
                · {{ larafire_t('Generated :time', ['time' => $report['generated_at']->diffForHumans()]) }}
            </div>
        </div>
    </div>
</div>

<div class="{{ larafire_grid() }} mb-3">
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card :label="larafire_t('Attacks')" :value="locale_number($totals['attacks'])" :icon="larafire_icon('ph-warning-octagon')" color="danger" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card :label="larafire_t('Blocked IPs')" :value="locale_number($totals['blacklist'])" :icon="larafire_icon('ph-prohibit')" color="warning" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card :label="larafire_t('High severity')" :value="locale_number($totals['high'])" :icon="larafire_icon('ph-shield-warning')" color="info" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            :label="larafire_t('WAF status')"
            :value="$totals['waf_enabled'] ? 'On' : 'Off'"
            :icon="larafire_icon('ph-shield-check')"
            :color="$totals['waf_enabled'] ? 'success' : 'danger'" />
    </div>
</div>

@if (! empty($report['highlights']))
<div class="card mb-3">
    <div class="card-header bg-transparent py-3">
        <div class="fw-semibold card-title mb-0">{{ larafire_t('Highlighted facts') }}</div>
        <div class="fs-xs text-muted">{{ larafire_t('Executive takeaways for this reporting window') }}</div>
    </div>
    <div class="card-body">
        <div class="d-flex flex flex-wrap gap-3" style="display:flex;flex-wrap:wrap;gap:.75rem;">
            @foreach ($report['highlights'] as $fact)
                @php
                    $toneKey = $fact['tone'] ?? 'info';
                    $panelClass = match ($toneKey) {
                        'ok' => 'border-success-subtle bg-success-subtle',
                        'warn' => 'border-warning-subtle bg-warning-subtle',
                        'critical' => 'border-danger-subtle bg-danger-subtle',
                        default => 'border-primary-subtle',
                    };
                    $panelStyle = $toneKey === 'info'
                        ? 'background:rgba(var(--fd-accent-rgb, var(--bs-primary-rgb, 99, 102, 241)),.08);'
                        : null;
                    $iconTone = match ($toneKey) {
                        'ok' => 'success',
                        'warn' => 'warning',
                        'critical' => 'danger',
                        default => 'primary',
                    };
                @endphp
                <div class="larafire-highlight" style="flex:1 1 11rem;min-width:11rem;">
                    <div class="border rounded-3 h-100 p-3 {{ $panelClass }}" @if ($panelStyle) style="{{ $panelStyle }}" @endif>
                        <div class="d-flex flex align-items-start items-start justify-content-between justify-between gap-2 mb-2">
                            <div class="fs-xs text-uppercase text-muted fw-semibold">{{ $fact['label'] }}</div>
                            <x-firewall::icon-tile :icon="$fact['icon'] ?? 'ph-sparkle'" size="sm" :tone="$iconTone" />
                        </div>
                        <div class="fw-bold text-truncate" title="{{ $fact['value'] }}">{{ $fact['value'] }}</div>
                        <div class="fs-xs text-muted mt-1">{{ $fact['detail'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endif

<div class="{{ larafire_grid() }} mb-3">
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card h-100">
            <div class="card-header bg-transparent py-3">
                <div class="fw-semibold">{{ larafire_t('Top rules') }}</div>
                <div class="fs-xs text-muted">{{ larafire_t('Most triggered detectors') }}</div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">{{ larafire_t('Rule') }}</th>
                                <th class="pe-3 text-end">{{ larafire_t('Hits') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($report['by_middleware'] as $row)
                            <tr>
                                <td class="ps-3 small">{{ $row['label'] }}</td>
                                <td class="pe-3 text-end"><span class="badge bg-secondary-subtle text-secondary">{{ locale_number($row['hits']) }}</span></td>
                            </tr>
                            @empty
                            <tr><td colspan="2" class="text-muted text-center py-4">{{ larafire_t('No attacks in this period.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card h-100">
            <div class="card-header bg-transparent py-3">
                <div class="fw-semibold">{{ larafire_t('Top attacking IPs') }}</div>
                <div class="fs-xs text-muted">{{ larafire_t('Highest hit volume') }}</div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">{{ larafire_t('IP') }}</th>
                                <th class="pe-3 text-end">{{ larafire_t('Hits') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($report['top_ips'] as $row)
                            <tr>
                                <td class="ps-3 font-monospace small">{{ $row['ip'] }}</td>
                                <td class="pe-3 text-end"><span class="badge bg-danger-subtle text-danger">{{ locale_number($row['hits']) }}</span></td>
                            </tr>
                            @empty
                            <tr><td colspan="2" class="text-muted text-center py-4">{{ larafire_t('No attacking IPs.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header bg-transparent py-3">
        <div>
            <div class="fw-semibold card-title mb-0">{{ larafire_t('Recent attacks') }}</div>
            <div class="fs-xs text-muted">{{ larafire_t('Latest blocked requests in this period') }}</div>
        </div>
        @can('View Firewall Logs')
            <a href="{{ route('admin.firewall.logs.index') }}" class="btn btn-sm btn-light border ms-auto ml-auto">{{ larafire_t('All logs') }}</a>
        @endcan
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-3">{{ larafire_t('Time') }}</th>
                    <th>{{ larafire_t('IP') }}</th>
                    <th>{{ larafire_t('Channel') }}</th>
                    <th>{{ larafire_t('Rule') }}</th>
                    <th>{{ larafire_t('Level') }}</th>
                    <th class="pe-3">{{ larafire_t('URL') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['recent'] as $log)
                <tr>
                    <td class="ps-3 small text-muted text-nowrap">{{ $log->created_at?->diffForHumans() }}</td>
                    <td class="font-monospace small">{{ $log->ip }}</td>
                    <td>
                        @if ($log->channel)
                            <span class="badge bg-light text-muted border">{{ strtoupper($log->channel) }}</span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="small">{{ $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware) }}</td>
                    <td><x-firewall::level-badge :level="$log->level" /></td>
                    <td class="pe-3 small"><x-truncated-text :text="$log->url" :limit="48" /></td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">{{ larafire_t('No attacks logged for this period.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@can('Edit Firewall Settings')
    @include('firewall::partials.send-report-modal', [
        'recipients' => $recipients ?? [],
        'defaultDays' => $report['period_days'] ?? null,
    ])
@endcan
@endsection
