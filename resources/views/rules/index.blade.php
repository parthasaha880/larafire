@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ larafire_t('Rules') }}</span>
@endsection

@section('content')
@php
    $activePct = $stats['total'] > 0 ? (int) round(($stats['enabled'] / $stats['total']) * 100) : 0;
    $groupIcons = [
        'custom' => 'ph-sliders-horizontal',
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
        'swear' => 'ph-prohibit',
        'url' => 'ph-path',
        'xss' => 'ph-brackets-angle',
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

<x-firewall::brand-header
    :title="larafire_t('Rules')"
    :subtitle="larafire_t('Detection patterns that power SQLi, XSS, LFI, bots and more')">
    <x-slot name="actions">
        {{-- Direct children of Foundation .fd-page-actions stay in one row --}}
        @can('Generate Firewall Rules')
            <form action="{{ route('admin.firewall.rules.generate-defaults') }}" method="POST" class="inline m-0">
                @csrf
                <button type="submit" class="btn btn-sm btn-light">
                    <i class="{{ larafire_icon('ph-magic-wand') }}"></i>{{ larafire_t('Generate defaults') }}
                </button>
            </form>
        @endcan
        @can('View Firewall Rules')
            <a href="{{ route('admin.firewall.rules.export', array_filter(['group' => request('group')])) }}" class="btn btn-sm btn-light">
                <i class="{{ larafire_icon('ph-download-simple') }}"></i>{{ larafire_t('Export') }}
            </a>
        @endcan
        @can('Create Firewall Rule')
            <button type="button" class="btn btn-sm btn-light" onclick="document.getElementById('lf-rule-import').classList.toggle('d-none')">
                <i class="{{ larafire_icon('ph-upload-simple') }}"></i>{{ larafire_t('Import') }}
            </button>
        @endcan
        @if ($crs)
            <button type="button" class="btn btn-sm btn-light" onclick="document.getElementById('lf-rule-sources').classList.toggle('d-none')">
                <i class="{{ larafire_icon('ph-shield-star') }}"></i>{{ larafire_t('Core Rule Set') }}
            </button>
        @endif
        @can('Create Firewall Rule')
            <a href="{{ route('admin.firewall.rules.create') }}" class="btn btn-sm btn-primary">
                <i class="{{ larafire_icon('ph-plus') }}"></i>{{ larafire_t('Add rule') }}
            </a>
        @endcan
    </x-slot>
</x-firewall::brand-header>

@if ($errors->has('file'))
    <div class="alert alert-danger">{{ $errors->first('file') }}</div>
@endif

@can('Create Firewall Rule')
<div class="card mb-4 d-none" id="lf-rule-import">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.firewall.rules.import') }}" enctype="multipart/form-data" class="d-flex flex-wrap align-items-end gap-3">
            @csrf
            <div>
                <label class="form-label fw-semibold fs-sm" for="lf_import_file">{{ larafire_t('Rules file (JSON from Export)') }}</label>
                <input type="file" name="file" id="lf_import_file" accept=".json,application/json" class="form-control form-control-sm" required>
            </div>
            <div class="form-check mb-1">
                <input type="hidden" name="enable" value="0">
                <input class="form-check-input" type="checkbox" name="enable" value="1" id="lf_import_enable" checked>
                <label class="form-check-label fs-sm" for="lf_import_enable">{{ larafire_t('Turn imported rules on') }}</label>
            </div>
            <button type="submit" class="btn btn-sm btn-primary"><i class="{{ larafire_icon('ph-upload-simple') }} me-1"></i>{{ larafire_t('Import rules') }}</button>
            <div class="form-text w-100 mb-0">{{ larafire_t('Rules that already exist are skipped; invalid ones are left out. Every import is in the audit log.') }}</div>
        </form>
    </div>
</div>
@endcan

@if ($crs)
    @include('firewall::rules._sources')
@endif

<div class="card mb-4">
    <div class="card-header">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-start gap-2">
                <x-firewall::icon-tile icon="ph-folders" size="sm" />
                <div>
                    <div class="card-title mb-1 h6">{{ larafire_t('Rule library') }}</div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                            {{ larafire_t(':count rules', ['count' => locale_number($stats['total'])]) }}
                        </span>
                        @if ($stats['custom'] > 0)
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                {{ larafire_t(':count custom', ['count' => locale_number($stats['custom'])]) }}
                            </span>
                        @endif
                    </div>
                    <div class="text-muted small">
                        <i class="{{ larafire_icon('ph-check-circle') }} me-1"></i>{{ larafire_t(':count enabled', ['count' => locale_number($stats['enabled'])]) }}
                        <span class="mx-1">·</span>
                        <i class="{{ larafire_icon('ph-prohibit') }} me-1"></i>{{ larafire_t(':count block', ['count' => locale_number($stats['block'])]) }}
                        <span class="mx-1">·</span>
                        <i class="{{ larafire_icon('ph-handshake') }} me-1"></i>{{ larafire_t(':count allow', ['count' => locale_number($stats['allow'])]) }}
                        <span class="mx-1">·</span>
                        <i class="{{ larafire_icon('ph-folders') }} me-1"></i>{{ larafire_t(':count groups', ['count' => locale_number($stats['groups'])]) }}
                    </div>
                </div>
            </div>
            <div class="text-end" style="min-width: 160px;">
                <div class="small text-muted text-uppercase fw-semibold mb-1">{{ larafire_t('Active coverage') }}</div>
                <div class="progress mb-1" style="height: 8px;">
                    <div class="progress-bar bg-success" style="width: {{ $activePct }}%;" role="progressbar"></div>
                </div>
                <div class="small fw-semibold">{{ larafire_t(':percent% enabled', ['percent' => locale_number($activePct)]) }}</div>
            </div>
        </div>
    </div>
</div>

@if ($ruleCount === 0)
<div class="card mb-4">
    <div class="card-body text-center py-5">
        <x-firewall::icon-tile icon="ph-shield-plus" size="lg" class="mb-3" style="width:64px;height:64px;font-size:1.75rem;" />
        <h5 class="fw-bold mb-2">{{ larafire_t('No firewall rules yet') }}</h5>
        <p class="text-muted mb-4 mx-auto" style="max-width:420px;">
            {{ larafire_t('Generate the built-in SQLi, XSS, LFI, URL scanner and bot defaults, then customize them to fit your app.') }}
        </p>
        @can('Generate Firewall Rules')
        <form action="{{ route('admin.firewall.rules.generate-defaults') }}" method="POST" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-primary px-4">
                <i class="{{ larafire_icon('ph-magic-wand') }} me-1"></i> {{ larafire_t('Generate default rules') }}
            </button>
        </form>
        @endcan
    </div>
</div>
@else

<div class="{{ larafire_grid() }} mb-4">
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            :label="larafire_t('Total Rules')"
            :value="locale_number($stats['total'])"
            :icon="larafire_icon('ph-stack')"
            color="info"
            :caption="locale_number($stats['defaults']).' defaults · '.locale_number($stats['custom']).' custom'" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            :label="larafire_t('Enabled')"
            :value="locale_number($stats['enabled'])"
            :icon="larafire_icon('ph-toggle-right')"
            color="success"
            :caption="locale_number($stats['disabled']).' disabled'" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            :label="larafire_t('Block Rules')"
            :value="locale_number($stats['block'])"
            :icon="larafire_icon('ph-prohibit')"
            color="danger"
            :caption="larafire_t('Deny matching traffic')" />
    </div>
    <div class="{{ larafire_col(3, 3) }}">
        <x-stat-card
            :label="larafire_t('Allow Rules')"
            :value="locale_number($stats['allow'])"
            :icon="larafire_icon('ph-handshake')"
            color="warning"
            :caption="larafire_t('Trusted bots / referrers')" />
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
                <h2 class="card-title mb-0">{{ larafire_t('Rule groups') }}</h2>
                <span class="text-muted small ms-auto d-none d-md-inline">{{ larafire_t('Click a group to filter the table') }}</span>
                @if (request()->filled('group'))
                    <a href="{{ request()->fullUrlWithQuery(['group' => null, 'page' => null]) }}" class="btn btn-sm btn-light">
                        <i class="{{ larafire_icon('ph-x') }}"></i> {{ larafire_t('Clear') }}
                    </a>
                @endif
                @can('Edit Firewall Rule')
                    @foreach ([1 => ['ph-toggle-right', request()->filled('group') ? 'Turn group on' : 'Turn all on'], 0 => ['ph-toggle-left', request()->filled('group') ? 'Turn group off' : 'Turn all off']] as $lfOn => [$lfIcon, $lfText])
                        <form method="POST" action="{{ route('admin.firewall.rules.bulk') }}" class="d-inline m-0" data-lf-confirm="{{ larafire_t('Change every rule in this view?') }}" data-lf-confirm-title="{{ larafire_t($lfText) }}"
                              data-lf-confirm-ok="{{ larafire_t('Continue') }}" data-lf-confirm-tone="warning" data-lf-confirm-icon="{{ $lfIcon }}">
                            @csrf
                            <input type="hidden" name="group" value="{{ request('group') }}">
                            <input type="hidden" name="enabled" value="{{ $lfOn }}">
                            <button type="submit" class="btn btn-sm btn-light border"><i class="{{ larafire_icon($lfIcon) }}"></i> {{ larafire_t($lfText) }}</button>
                        </form>
                    @endforeach
                @endcan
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
                                                />
                                                <div class="min-w-0">
                                                    <div class="fw-semibold text-uppercase text-truncate">{{ $row->group }}</div>
                                                    <div class="small text-muted text-truncate" title="{{ $label }}">{{ $label }}</div>
                                                </div>
                                            </div>
                                            @if ($isActive)
                                                <span class="badge bg-primary flex-shrink-0">{{ larafire_t('Active') }}</span>
                                            @endif
                                        </div>

                                        <div class="d-flex align-items-end justify-content-between gap-2 mb-2">
                                            <div>
                                                <div class="fs-4 fw-bold lh-1">{{ locale_number($row->total) }}</div>
                                                <div class="small text-muted">{{ larafire_t('rules') }}</div>
                                            </div>
                                            <span @class([
                                                'badge',
                                                'bg-primary' => $isActive,
                                                'bg-success-subtle text-success border border-success-subtle' => ! $isActive,
                                            ])>
                                                {{ locale_number($row->enabled_count) }} on · {{ locale_number($enabledPct) }}%
                                            </span>
                                        </div>

                                        <div class="progress" style="height:6px;" title="{{ larafire_t('Share of largest group') }}">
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
                <h2 class="card-title mb-0">{{ larafire_t('Distribution') }}</h2>
            </div>
            <div class="card-body">
                <div class="text-muted small mb-2">{{ larafire_t('Rules by detector group') }}</div>
                <div id="firewall-rules-group-chart" style="height: 280px;"></div>
            </div>
        </div>
    </div>
</div>

{{-- Filters + table --}}
<x-search-card>
    <div class="{{ larafire_col(3) }}">
        {!! \Larafire\Support\Form::label('search', larafire_t('Search'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::text('search', request('search'), ['class' => 'form-control form-control-sm', 'placeholder' => larafire_t('Name or pattern…')]) !!}
    </div>
    <div class="{{ larafire_col(2) }}">
        {!! \Larafire\Support\Form::label('group', larafire_t('Group'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('group', ['' => larafire_t('All')] + $ruleLabels, request('group'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
    <div class="{{ larafire_col(2) }}">
        {!! \Larafire\Support\Form::label('action', larafire_t('Action'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('action', ['' => larafire_t('All')] + $actionLabels, request('action'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
    <div class="{{ larafire_col(2) }}">
        {!! \Larafire\Support\Form::label('enabled', larafire_t('Status'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('enabled', ['' => larafire_t('All'), '1' => larafire_t('Enabled'), '0' => larafire_t('Disabled')], request('enabled'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
    <div class="{{ larafire_col(2) }}">
        {!! \Larafire\Support\Form::label('source', larafire_t('Source'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('source', ['' => larafire_t('All'), 'own' => larafire_t('Your rules'), 'crs' => 'OWASP CRS', 'feed' => larafire_t('Rule feed')], request('source'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
</x-search-card>

<x-table-view-pagination
    :title="larafire_t('Rule catalog')"
    :data="$rules"
    empty-message="No rules match your filters."
    empty-icon="ph ph-magnifying-glass">
    <x-slot name="actions">
        <x-table-actions>
            @can('Generate Firewall Rules')
                <form action="{{ route('admin.firewall.rules.generate-defaults') }}" method="POST" class="inline m-0">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-light" title="{{ larafire_t('Generate defaults') }}">
                        <i class="{{ larafire_icon('ph-magic-wand') }}"></i>{{ larafire_t('Generate defaults') }}
                    </button>
                </form>
            @endcan
            @can('Create Firewall Rule')
                <x-table-action
                    :href="route('admin.firewall.rules.create')"
                    icon="ph ph-plus"
                    :title="larafire_t('Add rule')" />
            @endcan
        </x-table-actions>
    </x-slot>

    <thead>
        <tr>
            <th>#</th>
            <th>{{ larafire_t('Group') }}</th>
            <th>{{ larafire_t('Name') }}</th>
            <th>{{ larafire_t('Action') }}</th>
            <th>{{ larafire_t('Match') }}</th>
            <th>{{ larafire_t('Pattern') }}</th>
            <th>{{ larafire_t('Channels') }}</th>
            <th><a href="{{ request()->fullUrlWithQuery(['sort' => request('sort') === 'hits' ? null : 'hits', 'page' => null]) }}" class="text-reset text-decoration-none">{{ larafire_t('Hits') }}@if (request('sort') === 'hits') ↓@endif</a></th>
            <th>{{ larafire_t('Status') }}</th>
            <th class="text-end">{{ larafire_t('Actions') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rules as $rule)
            <tr class="firewall-rule-row {{ $rule->is_enabled ? '' : 'opacity-60' }}" data-rule-id="{{ $rule->id }}">
                <td class="text-muted small">{{ $rule->id }}</td>
                <td>
                    <div class="fw-semibold text-uppercase">{{ $rule->group }}</div>
                    <div class="small text-muted text-truncate" style="max-width:11rem;">
                        {{ $ruleLabels[$rule->group] ?? '' }}
                    </div>
                </td>
                <td>
                    <div class="fw-semibold">{{ $rule->name }}</div>
                    @if ($rule->is_default)
                        <span class="badge bg-light text-muted border">{{ larafire_t('Default') }}</span>
                    @else
                        <span class="badge bg-info-subtle text-info border border-info-subtle">{{ larafire_t('Custom') }}</span>
                    @endif
                </td>
                <td>
                    @php
                        $lfTone = match ($rule->action) {
                            'allow' => 'success', 'log' => 'secondary', 'challenge', 'captcha' => 'info', 'rate_limit' => 'warning', default => 'danger',
                        };
                    @endphp
                    <span class="badge bg-{{ $lfTone }}-subtle text-{{ $lfTone }} border border-{{ $lfTone }}-subtle">{{ $actionLabels[$rule->action] ?? ucfirst((string) $rule->action) }}</span>
                    @if ($rule->severity)
                        <div class="small text-muted mt-1">{{ larafire_t(ucfirst((string) $rule->severity)) }}</div>
                    @endif
                </td>
                <td>
                    <span class="badge bg-secondary-subtle text-secondary border">{{ $rule->match_type === 'conditions' ? larafire_t('Conditions') : $rule->match_type }}</span>
                </td>
                <td>
                    <code class="small">{{ \Illuminate\Support\Str::limit($rule->pattern, 56) }}</code>
                </td>
                <td>
                    @if ($rule->channelList())
                        @foreach ($rule->channelList() as $ruleChannel)
                            <span class="badge bg-info-subtle text-info border border-info-subtle">{{ larafire_t($ruleChannel === 'api' ? 'API' : ucfirst($ruleChannel)) }}</span>
                        @endforeach
                    @else
                        <span class="badge bg-secondary-subtle text-secondary border">{{ larafire_t('All') }}</span>
                    @endif
                </td>
                <td class="small text-nowrap">
                    {{ locale_number((int) ($rule->hits ?? 0)) }}
                    @if ($rule->last_hit_at)
                        <div class="text-muted" title="{{ $rule->last_hit_at->format('Y-m-d H:i:s') }}">{{ $rule->last_hit_at->diffForHumans() }}</div>
                    @endif
                </td>
                <td class="firewall-rule-status">
                    <x-status-badge :active="(bool) $rule->is_enabled" />
                    @if ($rule->starts_at || $rule->expires_at)
                        @php $lfState = $rule->scheduleState(); @endphp
                        <div class="mt-1">
                            <span @class(['badge border', 'bg-warning-subtle text-warning border-warning-subtle' => $lfState === 'scheduled', 'bg-secondary-subtle text-secondary' => $lfState === 'expired', 'bg-info-subtle text-info border-info-subtle' => $lfState === 'active'])
                                title="{{ trim(($rule->starts_at ? larafire_t('From').' '.$rule->starts_at->format('Y-m-d H:i') : '').' '.($rule->expires_at ? larafire_t('Until').' '.$rule->expires_at->format('Y-m-d H:i') : '')) }}">
                                {{ match ($lfState) { 'scheduled' => larafire_t('Scheduled'), 'expired' => larafire_t('Expired'), default => $rule->expires_at ? larafire_t('Until :date', ['date' => $rule->expires_at->format('M j, H:i')]) : larafire_t('Active') } }}
                            </span>
                        </div>
                    @endif
                </td>
                <td class="text-end">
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
                                <i class="{{ larafire_icon('ph-pencil-simple') }} me-2"></i>{{ larafire_t('Edit') }}
                            </x-dropdown-link>
                        @endcan
                        @can('Delete Firewall Rule')
                            <button type="button" class="dropdown-item text-danger swal-delete"
                                data-url="{{ route('admin.firewall.rules.destroy', $rule) }}"
                                data-text="{{ larafire_t('Delete this firewall rule?') }}">
                                <i class="{{ larafire_icon('ph-trash') }} me-2"></i>{{ larafire_t('Delete') }}
                            </button>
                        @endcan
                    </x-dropdown-menu>
                </td>
            </tr>
        @endforeach
    </tbody>
</x-table-view-pagination>
@endif
@endsection

@if ($ruleCount > 0)
@push('scripts')
@include('firewall::partials.echarts-loader')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    const enabledBadge = () => `<span class="badge border bg-success-subtle text-success border-success-subtle">{{ larafire_t('Enabled') }}</span>`;
    const disabledBadge = () => `<span class="badge border bg-secondary-subtle text-secondary">{{ larafire_t('Disabled') }}</span>`;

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
                throw new Error(payload.message || @json(larafire_t('Unable to update rule.')));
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

            window.toast?.('success', @json(larafire_t('Success')), payload.message);
        } catch (error) {
            window.toast?.('error', @json(larafire_t('Error')), error.message || @json(larafire_t('Unable to update rule.')));
        } finally {
            button.dataset.loading = '0';
            button.classList.remove('disabled');
        }
    });

    window.larafireLoadEcharts(function () {
        const el = document.getElementById('firewall-rules-group-chart');
        if (! el) {
            return;
        }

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
    });
});
</script>
@endpush
@endif
