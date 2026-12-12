@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ __('firewall::menu.firewall_ips') }}</span>
@endsection

@section('content')
<x-search-card>
    <div class="{{ larafire_col(4) }}">
        {!! \Larafire\Support\Form::label('search', __('firewall::ui.search'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::text('search', request('search'), ['class' => 'form-control form-control-sm', 'placeholder' => 'IP or reason…']) !!}
    </div>
    <div class="{{ larafire_col(3) }}">
        {!! \Larafire\Support\Form::label('type', 'Type', ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('type', ['' => 'All', 'blacklist' => 'Blacklist', 'whitelist' => 'Whitelist'], request('type'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
</x-search-card>

<x-table-view-pagination title="Firewall IPs" :data="$ips">
    <x-slot name="actions">
        <x-table-actions>
            @can('Create Firewall IP')
                <x-table-action :href="route('admin.firewall.ips.create')" icon="ph ph-plus" title="Add IP" />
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
        @foreach ($ips as $ip)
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
                        <i class="{{ larafire_icon('ph-pencil-simple') }} me-2"></i> Edit
                    </x-dropdown-link>
                    @endcan
                    @can('Delete Firewall IP')
                    <button type="button" class="dropdown-item text-danger swal-delete"
                        data-url="{{ route('admin.firewall.ips.destroy', $ip) }}"
                        data-text="Delete this firewall IP entry?">
                        <i class="{{ larafire_icon('ph-trash') }} me-2"></i> Delete
                    </button>
                    @endcan
                </x-dropdown-menu>
            </td>
        </tr>
        @endforeach
    </tbody>
</x-table-view-pagination>
@endsection
