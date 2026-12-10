@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ __('firewall::menu.firewall_logs') }}</span>
<a href="#filter-collapse" class="ms-auto text-primary d-flex align-items-center pe-3" data-bs-toggle="collapse" title="Filter">
    <i class="ph-funnel"></i>
</a>
@endsection

@section('content')
<div class="collapse @if(request()->hasAny(['search', 'middleware', 'level', 'ip'])) show @endif" id="filter-collapse">
    <x-search-card>
        <div class="col-md-3 mb-2">
            {!! Form::label('search', 'Search', ['class' => 'form-label fs-sm']) !!}
            {!! Form::text('search', request('search'), ['class' => 'form-control form-control-sm', 'placeholder' => 'IP, URL, rule…']) !!}
        </div>
        <div class="col-md-2 mb-2">
            {!! Form::label('ip', 'IP', ['class' => 'form-label fs-sm']) !!}
            {!! Form::text('ip', request('ip'), ['class' => 'form-control form-control-sm']) !!}
        </div>
        <div class="col-md-2 mb-2">
            {!! Form::label('middleware', 'Rule', ['class' => 'form-label fs-sm']) !!}
            {!! Form::select('middleware', ['' => 'All'] + $middlewareOptions, request('middleware'), ['class' => 'form-control form-control-sm']) !!}
        </div>
        <div class="col-md-2 mb-2">
            {!! Form::label('level', 'Level', ['class' => 'form-label fs-sm']) !!}
            {!! Form::select('level', ['' => 'All', 'low' => 'Low', 'medium' => 'Medium', 'high' => 'High'], request('level'), ['class' => 'form-control form-control-sm']) !!}
        </div>
    </x-search-card>
</div>

<x-table-view-pagination title="Firewall Logs" :data="$logs">
    <x-slot name="actions">
        <x-table-actions>
            @can('Delete Firewall Logs')
                <button type="button" class="btn btn-sm btn-outline-danger swal-delete"
                    data-url="{{ route('admin.firewall.logs.clear') }}"
                    data-text="Clear all firewall logs? This cannot be undone.">
                    <i class="ph-trash me-1"></i> Clear all
                </button>
            @endcan
        </x-table-actions>
    </x-slot>

    <thead>
        <tr>
            <th>#</th>
            <th>Time</th>
            <th>IP</th>
            <th>Rule</th>
            <th>Level</th>
            <th>Method</th>
            <th>URL</th>
            <th class="text-end">Action</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($logs as $log)
        <tr>
            <td class="text-muted small">{{ $log->id }}</td>
            <td class="small text-nowrap text-muted">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
            <td class="font-monospace small">{{ $log->ip }}</td>
            <td><span class="badge bg-primary-subtle text-primary">{{ $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware) }}</span></td>
            <td>
                @php
                    $levelClass = match ($log->level) {
                        'high' => 'bg-danger',
                        'low' => 'bg-secondary',
                        default => 'bg-warning text-dark',
                    };
                @endphp
                <span class="badge {{ $levelClass }}">{{ $log->level }}</span>
            </td>
            <td class="small">{{ $log->method }}</td>
            <td class="small" style="max-width:240px;">
                <x-truncated-text :text="$log->url" :limit="50" />
            </td>
            <td class="text-end">
                <x-dropdown-menu>
                    @can('View Firewall Logs')
                    <x-dropdown-link :url="route('admin.firewall.logs.show', $log)">
                        <i class="ph-eye me-2"></i> View
                    </x-dropdown-link>
                    @endcan
                    @can('Delete Firewall Logs')
                    <button type="button" class="dropdown-item text-danger swal-delete"
                        data-url="{{ route('admin.firewall.logs.destroy', $log) }}"
                        data-text="Delete this log entry?">
                        <i class="ph-trash me-2"></i> Delete
                    </button>
                    @endcan
                </x-dropdown-menu>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="8" class="text-center text-muted">No firewall logs yet.</td>
        </tr>
        @endforelse
    </tbody>
</x-table-view-pagination>
@endsection
