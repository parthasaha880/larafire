@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ larafire_t('Attack logs') }}</span>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

@if ($incidents)
    @php $statusLabels = \Larafire\Models\FirewallLog::statusLabels(); @endphp
    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="{{ larafire_t('Incident status') }}">
        @foreach (['open' => 'danger', 'investigating' => 'warning', 'resolved' => 'success', 'false_positive' => 'secondary'] as $lfStatus => $lfTone)
            @php $lfActive = request('status') === $lfStatus; @endphp
            <a href="{{ request()->fullUrlWithQuery(['status' => $lfActive ? null : $lfStatus, 'page' => null]) }}"
               @class(['btn btn-sm border', 'btn-'.$lfTone => $lfActive, 'btn-light' => ! $lfActive])>
                {{ $statusLabels[$lfStatus] }} <span class="badge bg-{{ $lfTone }}-subtle text-{{ $lfTone }} ms-1">{{ locale_number($statusCounts[$lfStatus] ?? 0) }}</span>
            </a>
        @endforeach
    </div>
@endif

<x-search-card>
    <div class="{{ larafire_col(3) }}">
        {!! \Larafire\Support\Form::label('search', larafire_t('Search'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::text('search', request('search'), ['class' => 'form-control form-control-sm', 'placeholder' => larafire_t('IP, URL, rule…')]) !!}
    </div>
    <div class="{{ larafire_col(2) }}">
        {!! \Larafire\Support\Form::label('ip', larafire_t('IP'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::text('ip', request('ip'), ['class' => 'form-control form-control-sm']) !!}
    </div>
    <div class="{{ larafire_col(2) }}">
        {!! \Larafire\Support\Form::label('middleware', larafire_t('Rule'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('middleware', ['' => larafire_t('All')] + $middlewareOptions, request('middleware'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
    <div class="{{ larafire_col(2) }}">
        {!! \Larafire\Support\Form::label('level', larafire_t('Level'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('level', ['' => larafire_t('All'), 'low' => larafire_t('Low'), 'medium' => larafire_t('Medium'), 'high' => larafire_t('High'), 'monitor' => larafire_t('Monitor')], request('level'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
    @if ($countryOptions !== [])
        <div class="{{ larafire_col(2) }}">
            {!! \Larafire\Support\Form::label('country', larafire_t('Country'), ['class' => 'form-label fs-sm']) !!}
            {!! \Larafire\Support\Form::select('country', ['' => larafire_t('All')] + array_combine($countryOptions, array_map(fn ($c) => \Larafire\Support\Countries::all()[$c] ?? $c, $countryOptions)), request('country'), ['class' => 'form-control form-control-sm select']) !!}
        </div>
    @endif
    @if (! empty($tenantOptions))
        <div class="{{ larafire_col(2) }}">
            {!! \Larafire\Support\Form::label('tenant', larafire_t('Tenant'), ['class' => 'form-label fs-sm']) !!}
            {!! \Larafire\Support\Form::select('tenant', ['' => larafire_t('All'), '-' => larafire_t('No tenant')] + array_combine($tenantOptions, $tenantOptions), request('tenant'), ['class' => 'form-control form-control-sm select']) !!}
        </div>
    @endif
    @if ($incidents)
        <div class="{{ larafire_col(2) }}">
            {!! \Larafire\Support\Form::label('status', larafire_t('Status'), ['class' => 'form-label fs-sm']) !!}
            {!! \Larafire\Support\Form::select('status', ['' => larafire_t('All')] + \Larafire\Models\FirewallLog::statusLabels(), request('status'), ['class' => 'form-control form-control-sm select']) !!}
        </div>
    @endif
    <div class="{{ larafire_col(2) }}">
        <label for="lf_from" class="form-label fs-sm">{{ larafire_t('From') }}</label>
        <input type="date" name="from" id="lf_from" value="{{ request('from') }}" class="form-control form-control-sm">
    </div>
    <div class="{{ larafire_col(2) }}">
        <label for="lf_to" class="form-label fs-sm">{{ larafire_t('To') }}</label>
        <input type="date" name="to" id="lf_to" value="{{ request('to') }}" class="form-control form-control-sm">
    </div>
</x-search-card>

<x-table-view-pagination :title="larafire_t('Firewall Logs')" :data="$logs">
    <x-slot name="actions">
        <x-table-actions>
            <a href="{{ route('admin.firewall.logs.export', request()->query()) }}" class="btn btn-sm btn-light border">
                <i class="{{ larafire_icon('ph-file-csv') }} me-1"></i> {{ larafire_t('Export CSV') }}
            </a>
            @if ($incidents && $canManage)
                <div class="d-inline-flex gap-1 align-items-center" id="lf-bulk-status">
                    <select form="lf-bulk-form" name="status" class="form-control form-control-sm select w-auto" aria-label="{{ larafire_t('Set status of selected') }}">
                        @foreach (\Larafire\Models\FirewallLog::statusLabels() as $lfValue => $lfLabel)
                            <option value="{{ $lfValue }}">{{ $lfLabel }}</option>
                        @endforeach
                    </select>
                    <button type="submit" form="lf-bulk-form" class="btn btn-sm btn-light border">{{ larafire_t('Set for selected') }}</button>
                </div>
            @endif
            @can('Delete Firewall Logs')
                <button type="button" class="btn btn-sm btn-outline-danger swal-delete"
                    data-url="{{ route('admin.firewall.logs.clear') }}"
                    data-text="{{ larafire_t('Clear all firewall logs? This cannot be undone.') }}">
                    <i class="{{ larafire_icon('ph-trash') }} me-1"></i> {{ larafire_t('Clear all') }}
                </button>
            @endcan
        </x-table-actions>
    </x-slot>

    <thead>
        <tr>
            @if ($incidents && $canManage)
                <th style="width:1%"><input type="checkbox" class="form-check-input" id="lf-select-all" aria-label="{{ larafire_t('Select all') }}"></th>
            @endif
            <th>#</th>
            <th>{{ larafire_t('Time') }}</th>
            <th>{{ larafire_t('IP') }}</th>
            <th>{{ larafire_t('Rule') }}</th>
            <th>{{ larafire_t('Level') }}</th>
            <th>{{ larafire_t('Method') }}</th>
            <th>{{ larafire_t('URL') }}</th>
            @if ($incidents)
                <th>{{ larafire_t('Status') }}</th>
            @endif
            <th class="text-end">{{ larafire_t('Action') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($logs as $log)
        <tr>
            @if ($incidents && $canManage)
                <td><input type="checkbox" class="form-check-input" name="ids[]" value="{{ $log->id }}" form="lf-bulk-form" aria-label="#{{ $log->id }}"></td>
            @endif
            <td class="text-muted small">{{ $log->id }}</td>
            <td class="small text-nowrap text-muted">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
            <td class="font-monospace small">
                <a href="{{ request()->fullUrlWithQuery(['ip' => $log->ip, 'page' => null]) }}" class="text-reset" title="{{ larafire_t('This IP\'s activity') }}">{{ $log->ip }}</a>
                @if ($log->country_code)<span class="text-muted ms-1">{{ $log->country_code }}</span>@endif
            </td>
            <td><span class="badge bg-primary-subtle text-primary">{{ $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware) }}</span></td>
            <td>
                <x-firewall::level-badge :level="$log->level" />
            </td>
            <td class="small">{{ $log->method }}</td>
            <td class="small" style="max-width:240px;">
                <x-truncated-text :text="$log->url" :limit="50" />
            </td>
            @if ($incidents)
                <td>@include('firewall::logs._status-badge', ['status' => $log->level === 'monitor' && ! $log->status ? null : $log->incidentStatus()])</td>
            @endif
            <td class="text-end">
                <x-dropdown-menu>
                    @can('View Firewall Logs')
                    <x-dropdown-link :url="route('admin.firewall.logs.show', $log)">
                        <i class="{{ larafire_icon('ph-eye') }} me-2"></i> {{ larafire_t('View') }}
                    </x-dropdown-link>
                    @endcan
                    @can('Delete Firewall Logs')
                    <button type="button" class="dropdown-item text-danger swal-delete"
                        data-url="{{ route('admin.firewall.logs.destroy', $log) }}"
                        data-text="{{ larafire_t('Delete this log entry?') }}">
                        <i class="{{ larafire_icon('ph-trash') }} me-2"></i> {{ larafire_t('Delete') }}
                    </button>
                    @endcan
                </x-dropdown-menu>
            </td>
        </tr>
        @endforeach
    </tbody>
</x-table-view-pagination>

@if ($incidents && $canManage)
    <form method="POST" action="{{ route('admin.firewall.logs.bulk-status') }}" id="lf-bulk-form" class="d-none">@csrf</form>
    <script>
    (function () {
        const all = document.getElementById('lf-select-all');
        if (all) {
            all.addEventListener('change', function () {
                document.querySelectorAll('input[name="ids[]"]').forEach(function (cb) { cb.checked = all.checked; });
            });
        }
    })();
    </script>
@endif
@endsection
