@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ __('firewall::menu.firewall_rules') }}</span>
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
    icon="ph ph-shield-plus">
    <x-slot name="actions">
        <div class="d-flex flex-wrap gap-2">
            @can('Generate Firewall Rules')
                <form action="{{ route('admin.firewall.rules.generate-defaults') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-light border">
                        <i class="{{ larafire_icon('ph-magic-wand') }} me-1"></i> Generate defaults
                    </button>
                </form>
            @endcan
            @can('Create Firewall Rule')
                <a href="{{ route('admin.firewall.rules.create') }}" class="btn btn-sm btn-primary">
                    <i class="{{ larafire_icon('ph-plus') }} me-1"></i> Add rule
                </a>
            @endcan
        </div>
    </x-slot>
</x-page-header>

<div class="card mb-4">
    <div class="card-header">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-start gap-2">
                <x-firewall::icon-tile icon="ph-folders" size="sm" />
                <div>
                    <div class="card-title mb-1 h6">Rule library</div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                            {{ locale_number($stats['total']) }} rules
                        </span>
                        @if ($stats['custom'] > 0)
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                {{ locale_number($stats['custom']) }} custom
                            </span>
                        @endif
                    </div>
                    <div class="text-muted small">
                        <i class="{{ larafire_icon('ph-check-circle') }} me-1"></i>{{ locale_number($stats['enabled']) }} enabled
                        <span class="mx-1">·</span>
                        <i class="{{ larafire_icon('ph-prohibit') }} me-1"></i>{{ locale_number($stats['block']) }} block
                        <span class="mx-1">·</span>
                        <i class="{{ larafire_icon('ph-handshake') }} me-1"></i>{{ locale_number($stats['allow']) }} allow
                        <span class="mx-1">·</span>
                        <i class="{{ larafire_icon('ph-folders') }} me-1"></i>{{ locale_number($stats['groups']) }} groups
                    </div>
                </div>
            </div>
            <div class="text-end" style="min-width: 160px;">
                <div class="small text-muted text-uppercase fw-semibold mb-1">Active coverage</div>
                <div class="progress mb-1" style="height: 8px;">
                    <div class="progress-bar bg-success" style="width: {{ $activePct }}%;" role="progressbar"></div>
                </div>
                <div class="small fw-semibold">{{ locale_number($activePct) }}% enabled</div>
            </div>
        </div>
    </div>
</div>

@if ($ruleCount === 0)
<div class="card mb-4">
    <div class="card-body text-center py-5">
        <x-firewall::icon-tile icon="ph-shield-plus" size="lg" class="mb-3" style="width:64px;height:64px;font-size:1.75rem;" />
        <h5 class="fw-bold mb-2">No firewall rules yet</h5>
        <p class="text-muted mb-4 mx-auto" style="max-width:420px;">
            Generate the built-in SQLi, XSS, LFI, URL scanner and bot defaults, then customize them to fit your app.
        </p>
        @can('Generate Firewall Rules')
        <form action="{{ route('admin.firewall.rules.generate-defaults') }}" method="POST" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-primary px-4">
                <i class="{{ larafire_icon('ph-magic-wand') }} me-1"></i> Generate default rules
            </button>
        </form>
        @endcan
    </div>
</div>
@else

<div class="{{ larafire_grid() }} mb-4">
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            label="Total Rules"
            :value="locale_number($stats['total'])"
            icon="ph-stack"
            color="info"
            :caption="locale_number($stats['defaults']).' defaults · '.locale_number($stats['custom']).' custom'" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            label="Enabled"
            :value="locale_number($stats['enabled'])"
            icon="ph-toggle-right"
            color="success"
            :caption="locale_number($stats['disabled']).' disabled'" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            label="Block Rules"
            :value="locale_number($stats['block'])"
            icon="ph-prohibit"
            color="danger"
            caption="Deny matching traffic" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            label="Allow Rules"
            :value="locale_number($stats['allow'])"
            icon="ph-handshake"
            color="warning"
            caption="Trusted bots / referrers" />
    </div>
</div>

{{-- Group overview + chart — host grid so Foundation/Tailwind and Bootstrap both layout correctly --}}
@php
    $groupTotalMax = max(1, (int) collect($byGroup)->max('total'));
@endphp
<div class="{{ larafire_grid() }} mb-4">
    <div class="{{ larafire_col(12, 8) }}">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-folders" size="sm" />
                <h2 class="card-title mb-0">Rule groups</h2>
                <span class="text-muted small ms-auto d-none d-md-inline">Click a group to filter the table</span>
                @if (request()->filled('group'))
                    <a href="{{ request()->fullUrlWithQuery(['group' => null, 'page' => null]) }}" class="btn btn-sm btn-light">
                        <i class="{{ larafire_icon('ph-x') }}"></i> Clear
                    </a>
                @endif
            </div>
            <div class="card-body">
                <div class="{{ larafire_grid() }}">
                    @foreach ($byGroup as $row)
                        @php
                            $isActive = request('group') === $row->group;
                            $icon = $groupIcons[$row->group] ?? 'ph-shield';
                            $href = request()->fullUrlWithQuery(['group' => $isActive ? null : $row->group, 'page' => null]);
                            $enabledPct = $row->total > 0
                                ? (int) round(($row->enabled_count / $row->total) * 100)
                                : 0;
                            $sharePct = (int) round(($row->total / $groupTotalMax) * 100);
                            $label = $ruleLabels[$row->group] ?? strtoupper($row->group);
                        @endphp
                        <div class="{{ larafire_col(6, 4) }}">
                            <a href="{{ $href }}" class="text-decoration-none text-body d-block h-100">
                                <div @class([
                                    'card h-100 mb-0',
                                    'border-primary' => $isActive,
                                    'bg-primary bg-opacity-10' => $isActive,
                                ])>
                                    <div class="card-body py-3">
                                        <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                            <div class="d-flex align-items-center gap-2 min-w-0">
                                                <x-firewall::icon-tile
                                                    :icon="$icon"
                                                    size="sm"
                                                    :tone="$isActive ? 'info' : 'primary'"
                                                    @class(['bg-primary text-white border-0' => $isActive])
                                                />
                                                <div class="min-w-0">
                                                    <div class="fw-semibold text-uppercase text-truncate">{{ $row->group }}</div>
                                                    <div class="small text-muted text-truncate" title="{{ $label }}">{{ $label }}</div>
                                                </div>
                                            </div>
                                            @if ($isActive)
                                                <span class="badge bg-primary flex-shrink-0">Active</span>
                                            @endif
                                        </div>

                                        <div class="d-flex align-items-end justify-content-between gap-2 mb-2">
                                            <div>
                                                <div class="fs-4 fw-bold lh-1">{{ locale_number($row->total) }}</div>
                                                <div class="small text-muted">rules</div>
                                            </div>
                                            <span @class([
                                                'badge',
                                                'bg-primary' => $isActive,
                                                'bg-success-subtle text-success border border-success-subtle' => ! $isActive,
                                            ])>
                                                {{ locale_number($row->enabled_count) }} on · {{ locale_number($enabledPct) }}%
                                            </span>
                                        </div>

                                        <div class="progress" style="height:6px;" title="Share of largest group">
                                            <div @class(['progress-bar', 'bg-primary' => $isActive, 'bg-success' => ! $isActive])
                                                role="progressbar"
                                                style="width: {{ $sharePct }}%;"
                                                aria-valuenow="{{ $sharePct }}"
                                                aria-valuemin="0"
                                                aria-valuemax="100"></div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="{{ larafire_col(12, 4) }}">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-chart-pie-slice" size="sm" tone="danger" />
                <h2 class="card-title mb-0">Distribution</h2>
            </div>
            <div class="card-body">
                <div class="text-muted small mb-2">Rules by detector group</div>
                <div id="firewall-rules-group-chart" style="height: 280px;"></div>
            </div>
        </div>
    </div>
</div>

{{-- Filters + table --}}
<x-search-card>
    <div class="{{ larafire_col(3) }}">
        {!! Form::label('search', __('firewall::ui.search'), ['class' => 'form-label fs-sm']) !!}
        {!! Form::text('search', request('search'), ['class' => 'form-control form-control-sm', 'placeholder' => 'Name or pattern…']) !!}
    </div>
    <div class="{{ larafire_col(3) }}">
        {!! Form::label('group', 'Group', ['class' => 'form-label fs-sm']) !!}
        {!! Form::select('group', ['' => 'All'] + $ruleLabels, request('group'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
    <div class="{{ larafire_col(2) }}">
        {!! Form::label('action', 'Action', ['class' => 'form-label fs-sm']) !!}
        {!! Form::select('action', ['' => 'All', 'block' => 'Block', 'allow' => 'Allow'], request('action'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
    <div class="{{ larafire_col(2) }}">
        {!! Form::label('enabled', 'Status', ['class' => 'form-label fs-sm']) !!}
        {!! Form::select('enabled', ['' => 'All', '1' => 'Enabled', '0' => 'Disabled'], request('enabled'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
</x-search-card>

<div class="card">
    <div class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
        <div class="d-flex align-items-center gap-2">
            <x-firewall::icon-tile icon="ph-list-checks" size="sm" style="width:36px;height:36px;" />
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
                        <i class="{{ larafire_icon('ph-magic-wand') }} me-1"></i> Generate defaults
                    </button>
                </form>
            @endcan
            @can('Create Firewall Rule')
                <a href="{{ route('admin.firewall.rules.create') }}" class="btn btn-sm btn-primary">
                    <i class="{{ larafire_icon('ph-plus') }} me-1"></i> Add rule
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
                            <x-firewall::icon-tile
                                :icon="$groupIcons[$rule->group] ?? 'ph-shield'"
                                size="sm"
                                style="width:28px;height:28px;font-size:.85rem;"
                            />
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
                                <i class="{{ larafire_icon('ph-check') }} me-1"></i>Allow
                            </span>
                        @else
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                <i class="{{ larafire_icon('ph-prohibit') }} me-1"></i>Block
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
                                <i class="{{ larafire_icon('ph-toggle-'.($rule->is_enabled ? 'left' : 'right')) }} me-2 firewall-rule-toggle-icon"></i>
                                <span class="firewall-rule-toggle-label">{{ $rule->is_enabled ? 'Disable' : 'Enable' }}</span>
                            </button>
                            <x-dropdown-link :url="route('admin.firewall.rules.edit', $rule)">
                                <i class="{{ larafire_icon('ph-pencil-simple') }} me-2"></i> Edit
                            </x-dropdown-link>
                            @endcan
                            @can('Delete Firewall Rule')
                            <button type="button" class="dropdown-item text-danger swal-delete"
                                data-url="{{ route('admin.firewall.rules.destroy', $rule) }}"
                                data-text="Delete this firewall rule?">
                                <i class="{{ larafire_icon('ph-trash') }} me-2"></i> Delete
                            </button>
                            @endcan
                        </x-dropdown-menu>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center text-muted py-5">
                        <i class="{{ larafire_icon('ph-magnifying-glass') }} fs-1 d-block mb-2 opacity-50"></i>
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
                icon.className = `ph ph-toggle-${enabled ? 'left' : 'right'} me-2 firewall-rule-toggle-icon`;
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
