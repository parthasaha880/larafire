@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ __('firewall::menu.firewall_report') }}</span>
@endsection

@section('content')
@php
    $totals = $report['totals'];
@endphp

<x-page-header
    title="Firewall Report"
    subtitle="Security summary for the selected period"
    icon="ph-chart-bar">
    <x-slot name="actions">
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.firewall.settings.index') }}" class="btn btn-sm btn-light border">
                <i class="ph-gear me-1"></i> Settings
            </a>
            <a href="{{ route('admin.firewall.report.print', ['days' => $report['period_days']]) }}" target="_blank" class="btn btn-sm btn-light border">
                <i class="ph-printer me-1"></i> Print
            </a>
            <a href="{{ route('admin.firewall.report.pdf', ['days' => $report['period_days']]) }}" class="btn btn-sm btn-light border">
                <i class="ph-file-pdf me-1"></i> PDF
            </a>
            @can('Edit Firewall Settings')
                <button type="button"
                    class="btn btn-sm btn-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#firewall-send-report-modal"
                    @disabled($recipients === [])>
                    <i class="ph-paper-plane-tilt me-1"></i> Send now
                </button>
            @endcan
        </div>
    </x-slot>
</x-page-header>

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

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('admin.firewall.report.show') }}" class="row g-2 align-items-end">
            <div class="col-sm-4 col-md-3">
                {!! Form::label('days', 'Period (days)', ['class' => 'form-label fs-sm mb-1']) !!}
                {!! Form::number('days', $report['period_days'], ['class' => 'form-control form-control-sm', 'min' => 1, 'max' => 90]) !!}
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-light border">Refresh</button>
            </div>
            <div class="col-auto ms-sm-auto">
                <div class="fs-xs text-muted">
                    {{ $report['from']->format('M j, Y') }} – {{ $report['to']->format('M j, Y') }}
                    · Generated {{ $report['generated_at']->diffForHumans() }}
                </div>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="dash-stat-card dash-stat-card-rose h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph-warning-octagon"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($totals['attacks']) }}</div>
                    <div class="dash-stat-label">Attacks</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="dash-stat-card dash-stat-card-amber h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph-prohibit"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($totals['blacklist']) }}</div>
                    <div class="dash-stat-label">Blocked IPs</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="dash-stat-card dash-stat-card-sky h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph-shield-warning"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($totals['high']) }}</div>
                    <div class="dash-stat-label">High severity</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="dash-stat-card dash-stat-card-{{ $totals['waf_enabled'] ? 'emerald' : 'rose' }} h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph-shield-check"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ $totals['waf_enabled'] ? 'On' : 'Off' }}</div>
                    <div class="dash-stat-label">WAF status</div>
                </div>
            </div>
        </div>
    </div>
</div>

@if (! empty($report['highlights']))
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-transparent py-3">
        <div class="fw-semibold">Highlighted facts</div>
        <div class="fs-xs text-muted">Executive takeaways for this reporting window</div>
    </div>
    <div class="card-body pt-0">
        <div class="row g-2">
            @foreach ($report['highlights'] as $fact)
                @php
                    $tone = match ($fact['tone'] ?? 'info') {
                        'ok' => 'border-success-subtle bg-success-subtle',
                        'warn' => 'border-warning-subtle bg-warning-subtle',
                        'critical' => 'border-danger-subtle bg-danger-subtle',
                        default => 'border-primary-subtle bg-primary-subtle bg-opacity-10',
                    };
                @endphp
                <div class="col-md-6 col-xl-4">
                    <div class="border rounded-3 h-100 p-3 {{ $tone }}">
                        <div class="fs-xs text-uppercase text-muted fw-semibold mb-1">{{ $fact['label'] }}</div>
                        <div class="fw-bold">{{ $fact['value'] }}</div>
                        <div class="fs-xs text-muted">{{ $fact['detail'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endif

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent py-3">
                <div class="fw-semibold">Top rules</div>
                <div class="fs-xs text-muted">Most triggered detectors</div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Rule</th>
                                <th class="pe-3 text-end">Hits</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($report['by_middleware'] as $row)
                            <tr>
                                <td class="ps-3 small">{{ $row['label'] }}</td>
                                <td class="pe-3 text-end"><span class="badge bg-secondary-subtle text-secondary">{{ locale_number($row['hits']) }}</span></td>
                            </tr>
                            @empty
                            <tr><td colspan="2" class="text-muted text-center py-4">No attacks in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent py-3">
                <div class="fw-semibold">Top attacking IPs</div>
                <div class="fs-xs text-muted">Highest hit volume</div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">IP</th>
                                <th class="pe-3 text-end">Hits</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($report['top_ips'] as $row)
                            <tr>
                                <td class="ps-3 font-monospace small">{{ $row['ip'] }}</td>
                                <td class="pe-3 text-end"><span class="badge bg-danger-subtle text-danger">{{ locale_number($row['hits']) }}</span></td>
                            </tr>
                            @empty
                            <tr><td colspan="2" class="text-muted text-center py-4">No attacking IPs.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
        <div>
            <div class="fw-semibold">Recent attacks</div>
            <div class="fs-xs text-muted">Latest blocked requests in this period</div>
        </div>
        @can('View Firewall Logs')
            <a href="{{ route('admin.firewall.logs.index') }}" class="btn btn-sm btn-light border">All logs</a>
        @endcan
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-3">Time</th>
                    <th>IP</th>
                    <th>Channel</th>
                    <th>Rule</th>
                    <th>Level</th>
                    <th class="pe-3">URL</th>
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
                    <td><span class="badge bg-{{ $log->level === 'high' ? 'danger' : ($log->level === 'low' ? 'secondary' : 'warning text-dark') }}">{{ ucfirst((string) $log->level) }}</span></td>
                    <td class="pe-3 small"><x-truncated-text :text="$log->url" :limit="48" /></td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">No attacks logged for this period.</td></tr>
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
