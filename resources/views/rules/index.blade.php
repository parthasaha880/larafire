@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ __('firewall::menu.firewall_rules') }}</span>
<a href="#filter-collapse" class="ms-auto text-primary d-flex align-items-center pe-3" data-bs-toggle="collapse" title="Filter">
    <i class="ph-funnel"></i>
</a>
@endsection

@section('content')
@php
    $activePct = $stats['total'] > 0 ? (int) round(($stats['enabled'] / $stats['total']) * 100) : 0;
    $groupIcons = [
        'ip' => 'ph-globe-hemisphere-west',
        'agent' => 'ph-device-mobile',
        'bot' => 'ph-robot',
        'country' => 'ph-map-trifold',
        'vpn' => 'ph-shield-warning',
        'lfi' => 'ph-folder-open',
        'php' => 'ph-code',
        'referrer' => 'ph-link',
        'rfi' => 'ph-cloud-arrow-down',
        'session' => 'ph-cookie',
        'sqli' => 'ph-database',
        'swear' => 'ph-chat-teardrop-slash',
        'url' => 'ph-path',
        'xss' => 'ph-code-block',
        'login' => 'ph-lock-key',
        'whitelist' => 'ph-check-circle',
    ];
@endphp

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<x-page-header
    title="Firewall Rules"
    subtitle="Detection patterns that power SQLi, XSS, LFI, bots and more"
    icon="ph-shield-plus">
    <x-slot name="actions">
        <div class="d-flex flex-wrap gap-2">
            @can('Generate Firewall Rules')
                <form action="{{ route('admin.firewall.rules.generate-defaults') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-light border">
                        <i class="ph-magic-wand me-1"></i> Generate defaults
                    </button>
                </form>
            @endcan
            @can('Create Firewall Rule')
                <a href="{{ route('admin.firewall.rules.create') }}" class="btn btn-sm btn-primary">
                    <i class="ph-plus me-1"></i> Add rule
                </a>
            @endcan
        </div>
    </x-slot>
</x-page-header>

{{-- Hero --}}
<div class="card border-0 shadow-sm mb-4 overflow-hidden">
    <div class="p-4" style="background: linear-gradient(135deg, rgba(3,105,161,.12) 0%, rgba(14,165,233,.07) 50%, rgba(34,197,94,.08) 100%);">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h5 class="mb-0 fw-bold" style="color:#0c4a6e;">Rule library</h5>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                        {{ locale_number($stats['total']) }} rules
                    </span>
                    @if ($stats['custom'] > 0)
                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                            {{ locale_number($stats['custom']) }} custom
                        </span>
                    @endif
                </div>
                <div class="text-muted fs-sm">
                    <i class="ph-check-circle me-1"></i>{{ locale_number($stats['enabled']) }} enabled
                    <span class="mx-2 text-black-50">·</span>
                    <i class="ph-prohibit me-1"></i>{{ locale_number($stats['block']) }} block
                    <span class="mx-2 text-black-50">·</span>
                    <i class="ph-handshake me-1"></i>{{ locale_number($stats['allow']) }} allow
                    <span class="mx-2 text-black-50">·</span>
                    <i class="ph-folders me-1"></i>{{ locale_number($stats['groups']) }} groups
                </div>
            </div>
            <div class="text-end" style="min-width:160px;">
                <div class="fs-xs text-muted text-uppercase fw-semibold mb-1">Active coverage</div>
                <div class="progress mb-1" style="height:8px;">
                    <div class="progress-bar bg-success" style="width: {{ $activePct }}%;" role="progressbar"></div>
                </div>
                <div class="fs-sm fw-semibold" style="color:#0c4a6e;">{{ locale_number($activePct) }}% enabled</div>
            </div>
        </div>
    </div>
</div>

@if ($ruleCount === 0)
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body text-center py-5">
        <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width:64px;height:64px;">
            <i class="ph-shield-plus fs-2"></i>
        </div>
        <h5 class="fw-bold mb-2">No firewall rules yet</h5>
        <p class="text-muted mb-4 mx-auto" style="max-width:420px;">
            Generate the built-in SQLi, XSS, LFI, URL scanner and bot defaults, then customize them to fit your app.
        </p>
        @can('Generate Firewall Rules')
        <form action="{{ route('admin.firewall.rules.generate-defaults') }}" method="POST" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-primary px-4">
                <i class="ph-magic-wand me-1"></i> Generate default rules
            </button>
        </form>
        @endcan
    </div>
</div>
@else

{{-- KPI cards --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="dash-stat-card dash-stat-card-sky h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph-stack"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($stats['total']) }}</div>
                    <div class="dash-stat-label">Total Rules</div>
                    <div class="dash-stat-meta">
                        <span class="dash-stat-dot dash-stat-dot-success"></span>
                        {{ locale_number($stats['defaults']) }} defaults · {{ locale_number($stats['custom']) }} custom
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dash-stat-card dash-stat-card-emerald h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph-toggle-right"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($stats['enabled']) }}</div>
                    <div class="dash-stat-label">Enabled</div>
                    <div class="dash-stat-meta">
                        <span class="dash-stat-dot dash-stat-dot-success"></span>
                        {{ locale_number($stats['disabled']) }} disabled
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dash-stat-card dash-stat-card-rose h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph-prohibit"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($stats['block']) }}</div>
                    <div class="dash-stat-label">Block Rules</div>
                    <div class="dash-stat-meta">
                        <span class="dash-stat-dot dash-stat-dot-danger"></span>
                        Deny matching traffic
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dash-stat-card dash-stat-card-amber h-100">
            <div class="dash-stat-card-accent" aria-hidden="true"></div>
            <div class="dash-stat-card-body">
                <div class="dash-stat-icon"><i class="ph-handshake"></i></div>
                <div class="dash-stat-content">
                    <div class="dash-stat-value">{{ locale_number($stats['allow']) }}</div>
                    <div class="dash-stat-label">Allow Rules</div>
                    <div class="dash-stat-meta">
                        <span class="dash-stat-dot dash-stat-dot-success"></span>
                        Trusted bots / referrers
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Group overview + chart --}}
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-primary bg-opacity-10 text-primary rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                        <i class="ph-folders"></i>
                    </div>
                    <div>
                        <div class="fw-semibold">Rule groups</div>
                        <div class="fs-xs text-muted">Click a group to filter the table</div>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div class="row g-2">
                    @foreach ($byGroup as $row)
                    @php
                        $isActive = request('group') === $row->group;
                        $icon = $groupIcons[$row->group] ?? 'ph-shield';
                        $href = request()->fullUrlWithQuery(['group' => $isActive ? null : $row->group, 'page' => null]);
                    @endphp
                    <div class="col-6 col-md-4 col-xl-3">
                        <a href="{{ $href }}" class="text-decoration-none">
                            <div class="border rounded-3 p-3 h-100 transition-all {{ $isActive ? 'border-primary bg-primary bg-opacity-10' : 'bg-body-tertiary' }}"
                                style="{{ $isActive ? '' : '' }}">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="rounded d-inline-flex align-items-center justify-content-center {{ $isActive ? 'bg-primary text-white' : 'bg-white text-primary' }}"
                                        style="width:28px;height:28px;">
                                        <i class="{{ $icon }}"></i>
                                    </span>
                                    <span class="fw-semibold fs-sm text-body text-truncate">
                                        {{ strtoupper($row->group) }}
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between align-items-end">
                                    <div>
                                        <div class="fs-4 fw-bold lh-1 text-body">{{ locale_number($row->total) }}</div>
                                        <div class="fs-xs text-muted">rules</div>
                                    </div>
                                    <span class="badge {{ $isActive ? 'bg-primary' : 'bg-success-subtle text-success border border-success-subtle' }}">
                                        {{ locale_number($row->enabled_count) }} on
                                    </span>
                                </div>
                            </div>
                        </a>
                    </div>
                    @endforeach
                </div>
                @if (request()->filled('group'))
                    <div class="mt-3">
                        <a href="{{ request()->fullUrlWithQuery(['group' => null, 'page' => null]) }}" class="btn btn-sm btn-light border">
                            <i class="ph-x me-1"></i> Clear group filter
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-danger bg-opacity-10 text-danger rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                        <i class="ph-chart-pie-slice"></i>
                    </div>
                    <div>
                        <div class="fw-semibold">Distribution</div>
                        <div class="fs-xs text-muted">Rules by detector group</div>
                    </div>
                </div>
            </div>
            <div class="card-body pt-2">
                <div id="firewall-rules-group-chart" style="height: 280px;"></div>
            </div>
        </div>
    </div>
</div>

{{-- Filters + table --}}
<div class="collapse @if(request()->hasAny(['search', 'group', 'action', 'enabled'])) show @endif" id="filter-collapse">
    <x-search-card>
        <div class="col-md-3 mb-2">
            {!! Form::label('search', 'Search', ['class' => 'form-label fs-sm']) !!}
            {!! Form::text('search', request('search'), ['class' => 'form-control form-control-sm', 'placeholder' => 'Name or pattern…']) !!}
        </div>
        <div class="col-md-3 mb-2">
            {!! Form::label('group', 'Group', ['class' => 'form-label fs-sm']) !!}
            {!! Form::select('group', ['' => 'All'] + $ruleLabels, request('group'), ['class' => 'form-control form-control-sm']) !!}
        </div>
        <div class="col-md-2 mb-2">
            {!! Form::label('action', 'Action', ['class' => 'form-label fs-sm']) !!}
            {!! Form::select('action', ['' => 'All', 'block' => 'Block', 'allow' => 'Allow'], request('action'), ['class' => 'form-control form-control-sm']) !!}
        </div>
        <div class="col-md-2 mb-2">
            {!! Form::label('enabled', 'Status', ['class' => 'form-label fs-sm']) !!}
            {!! Form::select('enabled', ['' => 'All', '1' => 'Enabled', '0' => 'Disabled'], request('enabled'), ['class' => 'form-control form-control-sm']) !!}
        </div>
    </x-search-card>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
        <div class="d-flex align-items-center gap-2">
            <div class="bg-primary bg-opacity-10 text-primary rounded d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                <i class="ph-list-checks"></i>
            </div>
            <div>
                <div class="fw-semibold">
                    Rule catalog
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1">{{ locale_number($rules->total()) }}</span>
                </div>
                <div class="fs-xs text-muted">Enable, edit or remove individual detection patterns</div>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('Generate Firewall Rules')
                <form action="{{ route('admin.firewall.rules.generate-defaults') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-primary">
                        <i class="ph-magic-wand me-1"></i> Generate defaults
                    </button>
                </form>
            @endcan
            @can('Create Firewall Rule')
                <a href="{{ route('admin.firewall.rules.create') }}" class="btn btn-sm btn-primary">
                    <i class="ph-plus me-1"></i> Add rule
                </a>
            @endcan
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-3" style="width:48px;">#</th>
                    <th>Group</th>
                    <th>Name</th>
                    <th>Action</th>
                    <th>Match</th>
                    <th>Pattern</th>
                    <th>Status</th>
                    <th class="text-end pe-3">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rules as $rule)
                <tr class="firewall-rule-row {{ $rule->is_enabled ? '' : 'opacity-60' }}" data-rule-id="{{ $rule->id }}">
                    <td class="ps-3 text-muted small">{{ $rule->id }}</td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="bg-primary bg-opacity-10 text-primary rounded d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:28px;height:28px;">
                                <i class="{{ $groupIcons[$rule->group] ?? 'ph-shield' }}"></i>
                            </span>
                            <div>
                                <div class="fw-semibold fs-sm text-uppercase">{{ $rule->group }}</div>
                                <div class="fs-xs text-muted text-truncate" style="max-width:140px;">
                                    {{ $ruleLabels[$rule->group] ?? '' }}
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="fw-semibold fs-sm">{{ $rule->name }}</div>
                        @if ($rule->is_default)
                            <span class="badge bg-light text-muted border">Default</span>
                        @else
                            <span class="badge bg-info-subtle text-info border border-info-subtle">Custom</span>
                        @endif
                    </td>
                    <td>
                        @if ($rule->action === 'allow')
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                <i class="ph-check me-1"></i>Allow
                            </span>
                        @else
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                <i class="ph-prohibit me-1"></i>Block
                            </span>
                        @endif
                    </td>
                    <td>
                        <span class="badge bg-secondary-subtle text-secondary border">{{ $rule->match_type }}</span>
                    </td>
                    <td>
                        <code class="fs-xs bg-body-tertiary px-2 py-1 rounded d-inline-block text-break" style="max-width:280px;">
                            {{ \Illuminate\Support\Str::limit($rule->pattern, 56) }}
                        </code>
                    </td>
                    <td class="firewall-rule-status">
                        @if ($rule->is_enabled)
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                <span class="d-inline-block rounded-circle bg-success me-1" style="width:6px;height:6px;"></span>
                                Enabled
                            </span>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary border">Disabled</span>
                        @endif
                    </td>
                    <td class="text-end pe-3">
                        <x-dropdown-menu>
                            @can('Edit Firewall Rule')
                            <button type="button"
                                class="dropdown-item firewall-rule-toggle"
                                data-url="{{ route('admin.firewall.rules.toggle', $rule) }}"
                                data-enabled="{{ $rule->is_enabled ? '1' : '0' }}">
                                <i class="ph-toggle-{{ $rule->is_enabled ? 'left' : 'right' }} me-2 firewall-rule-toggle-icon"></i>
                                <span class="firewall-rule-toggle-label">{{ $rule->is_enabled ? 'Disable' : 'Enable' }}</span>
                            </button>
                            <x-dropdown-link :url="route('admin.firewall.rules.edit', $rule)">
                                <i class="ph-pencil-simple me-2"></i> Edit
                            </x-dropdown-link>
                            @endcan
                            @can('Delete Firewall Rule')
                            <button type="button" class="dropdown-item text-danger swal-delete"
                                data-url="{{ route('admin.firewall.rules.destroy', $rule) }}"
                                data-text="Delete this firewall rule?">
                                <i class="ph-trash me-2"></i> Delete
                            </button>
                            @endcan
                        </x-dropdown-menu>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center text-muted py-5">
                        <i class="ph-magnifying-glass fs-1 d-block mb-2 opacity-50"></i>
                        No rules match your filters.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($rules->hasPages() || $rules->total() > 0)
        <div class="card-footer bg-transparent border-0 d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
            <div class="fs-sm text-muted">
                Showing {{ locale_number($rules->firstItem() ?? 0) }}–{{ locale_number($rules->lastItem() ?? 0) }}
                of {{ locale_number($rules->total()) }}
            </div>
            <div>
                {{ $rules->withQueryString()->links() }}
            </div>
        </div>
    @endif
</div>
@endif
@endsection

@if ($ruleCount > 0)
@push('scripts')
<script src="{{ asset('assets/js/vendor/visualization/echarts/echarts.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    const enabledBadge = () => `
        <span class="badge bg-success-subtle text-success border border-success-subtle">
            <span class="d-inline-block rounded-circle bg-success me-1" style="width:6px;height:6px;"></span>
            Enabled
        </span>`;

    const disabledBadge = () => `<span class="badge bg-secondary-subtle text-secondary border">Disabled</span>`;

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.firewall-rule-toggle');
        if (! button) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (button.dataset.loading === '1') {
            return;
        }

        const url = button.dataset.url;
        const row = button.closest('tr.firewall-rule-row');
        if (! url || ! row) {
            return;
        }

        button.dataset.loading = '1';
        button.classList.add('disabled');

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken || '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({}),
            });

            const payload = await response.json();
            if (! response.ok || ! payload.success) {
                throw new Error(payload.message || 'Unable to update rule.');
            }

            const enabled = !! payload.is_enabled;
            button.dataset.enabled = enabled ? '1' : '0';

            const label = button.querySelector('.firewall-rule-toggle-label');
            const icon = button.querySelector('.firewall-rule-toggle-icon');
            if (label) {
                label.textContent = enabled ? 'Disable' : 'Enable';
            }
            if (icon) {
                icon.className = `ph-toggle-${enabled ? 'left' : 'right'} me-2 firewall-rule-toggle-icon`;
            }

            const statusCell = row.querySelector('.firewall-rule-status');
            if (statusCell) {
                statusCell.innerHTML = enabled ? enabledBadge() : disabledBadge();
            }

            row.classList.toggle('opacity-60', ! enabled);

            // Close open dropdown if Bootstrap is available.
            const dropdownToggle = button.closest('.dropdown')?.querySelector('[data-bs-toggle="dropdown"]');
            if (dropdownToggle && window.bootstrap?.Dropdown) {
                window.bootstrap.Dropdown.getOrCreateInstance(dropdownToggle).hide();
            }

            window.toast?.('success', 'Success', payload.message);
        } catch (error) {
            window.toast?.('error', 'Error', error.message || 'Unable to update rule.');
        } finally {
            button.dataset.loading = '0';
            button.classList.remove('disabled');
        }
    });

    if (typeof echarts !== 'undefined') {
        const el = document.getElementById('firewall-rules-group-chart');
        if (el) {
            const data = @json($groupChart);
            const palette = ['#0369a1','#0ea5e9','#22c55e','#f59e0b','#ef4444','#8b5cf6','#14b8a6','#f97316','#64748b','#ec4899','#06b6d4','#84cc16'];
            const chart = echarts.init(el);

            chart.setOption({
                tooltip: {
                    trigger: 'item',
                    backgroundColor: 'rgba(15, 23, 42, 0.92)',
                    borderColor: 'transparent',
                    textStyle: { color: '#f8fafc', fontSize: 13 },
                    formatter: (p) => `${p.name}<br/>${p.value} rules (${p.percent}%)`,
                },
                legend: { type: 'scroll', bottom: 0, textStyle: { color: '#64748b', fontSize: 10 } },
                series: [{
                    type: 'pie',
                    radius: ['42%', '68%'],
                    center: ['50%', '42%'],
                    itemStyle: { borderRadius: 5, borderColor: '#fff', borderWidth: 2 },
                    label: { show: false },
                    data: data.map((row, i) => ({
                        name: row.name,
                        value: row.value,
                        itemStyle: { color: palette[i % palette.length] },
                    })),
                    animationDuration: 650,
                }],
            });

            window.addEventListener('resize', () => chart.resize());
        }
    }
});
</script>
@endpush
@endif
