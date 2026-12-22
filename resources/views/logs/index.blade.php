@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ larafire_t('Attack logs') }}</span>
@endsection

@section('content')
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
</x-search-card>

<x-table-view-pagination :title="larafire_t('Firewall Logs')" :data="$logs">
    <x-slot name="actions">
        <x-table-actions>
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
            <th>#</th>
            <th>{{ larafire_t('Time') }}</th>
            <th>{{ larafire_t('IP') }}</th>
            <th>{{ larafire_t('Rule') }}</th>
            <th>{{ larafire_t('Level') }}</th>
            <th>{{ larafire_t('Method') }}</th>
            <th>{{ larafire_t('URL') }}</th>
            <th class="text-end">{{ larafire_t('Action') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($logs as $log)
        <tr>
            <td class="text-muted small">{{ $log->id }}</td>
            <td class="small text-nowrap text-muted">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
            <td class="font-monospace small">{{ $log->ip }}</td>
            <td><span class="badge bg-primary-subtle text-primary">{{ $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware) }}</span></td>
            <td>
                <x-firewall::level-badge :level="$log->level" />
            </td>
            <td class="small">{{ $log->method }}</td>
            <td class="small" style="max-width:240px;">
                <x-truncated-text :text="$log->url" :limit="50" />
            </td>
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
@endsection
