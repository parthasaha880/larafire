@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ __('firewall::menu.firewall_ips') }}</span>
<a href="#filter-collapse" class="ms-auto text-primary d-flex align-items-center pe-3" data-bs-toggle="collapse" title="Filter">
    <i class="ph-funnel"></i>
</a>
@endsection

@section('content')
<div class="collapse @if(request()->hasAny(['search', 'type'])) show @endif" id="filter-collapse">
    <x-search-card>
        <div class="col-md-4 mb-2">
            {!! Form::label('search', 'Search', ['class' => 'form-label fs-sm']) !!}
            {!! Form::text('search', request('search'), ['class' => 'form-control form-control-sm', 'placeholder' => 'IP or reason…']) !!}
        </div>
        <div class="col-md-3 mb-2">
            {!! Form::label('type', 'Type', ['class' => 'form-label fs-sm']) !!}
            {!! Form::select('type', ['' => 'All', 'blacklist' => 'Blacklist', 'whitelist' => 'Whitelist'], request('type'), ['class' => 'form-control form-control-sm']) !!}
        </div>
    </x-search-card>
</div>

<x-table-view-pagination title="Firewall IPs" :data="$ips">
    <x-slot name="actions">
        <x-table-actions>
            @can('Create Firewall IP')
                <x-table-action :href="route('admin.firewall.ips.create')" icon="ph-plus" title="Add IP" />
            @endcan
        </x-table-actions>
    </x-slot>

    <thead>
        <tr>
            <th>#</th>
            <th>IP</th>
            <th>Type</th>
            <th>Reason</th>
            <th>Blocked until</th>
            <th>Source</th>
            <th class="text-end">Action</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($ips as $ip)
        <tr>
            <td class="text-muted small">{{ $ip->id }}</td>
            <td class="font-monospace">{{ $ip->ip }}</td>
            <td>
                @if ($ip->type === 'whitelist')
                    <span class="badge bg-success">Whitelist</span>
                @else
                    <span class="badge bg-danger">Blacklist</span>
                @endif
            </td>
            <td>{{ $ip->reason }}</td>
            <td class="small text-muted">
                {{ $ip->blocked_until?->format('Y-m-d H:i') ?? '—' }}
            </td>
            <td class="small">
                {{ $ip->is_manual ? 'Manual' : 'Auto' }}
                @if ($ip->creator)
                    <span class="text-muted">({{ $ip->creator->name ?? $ip->creator->email ?? ('#'.$ip->creator->getKey()) }})</span>
                @endif
            </td>
            <td class="text-end">
                <x-dropdown-menu>
                    @can('Edit Firewall IP')
                    <x-dropdown-link :url="route('admin.firewall.ips.edit', $ip)">
                        <i class="ph-pencil-simple me-2"></i> Edit
                    </x-dropdown-link>
                    @endcan
                    @can('Delete Firewall IP')
                    <button type="button" class="dropdown-item text-danger swal-delete"
                        data-url="{{ route('admin.firewall.ips.destroy', $ip) }}"
                        data-text="Delete this firewall IP entry?">
                        <i class="ph-trash me-2"></i> Delete
                    </button>
                    @endcan
                </x-dropdown-menu>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" class="text-center text-muted">No IP entries yet.</td>
        </tr>
        @endforelse
    </tbody>
</x-table-view-pagination>
@endsection
