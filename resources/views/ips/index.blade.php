@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ larafire_t('IP lists') }}</span>
@endsection

@section('content')
<x-search-card>
    <div class="{{ larafire_col(4) }}">
        {!! \Larafire\Support\Form::label('search', larafire_t('Search'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::text('search', request('search'), ['class' => 'form-control form-control-sm', 'placeholder' => larafire_t('IP or reason…')]) !!}
    </div>
    <div class="{{ larafire_col(3) }}">
        {!! \Larafire\Support\Form::label('type', larafire_t('Type'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('type', ['' => larafire_t('All'), 'blacklist' => larafire_t('Blacklist'), 'whitelist' => larafire_t('Whitelist')], request('type'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
</x-search-card>

<x-table-view-pagination :title="larafire_t('Firewall IPs')" :data="$ips">
    <x-slot name="actions">
        <x-table-actions>
            <x-table-action :href="route('admin.firewall.ip-history.index')" icon="ph ph-clock-counter-clockwise" :title="larafire_t('IP history')" />
            @can('Create Firewall IP')
                <x-table-action :href="route('admin.firewall.ips.create')" icon="ph ph-plus" :title="larafire_t('Add IP')" />
            @endcan
        </x-table-actions>
    </x-slot>

    <thead>
        <tr>
            <th>#</th>
            <th>{{ larafire_t('IP') }}</th>
            <th>{{ larafire_t('Type') }}</th>
            <th>{{ larafire_t('Reason') }}</th>
            <th>{{ larafire_t('Until') }}</th>
            <th>{{ larafire_t('Source') }}</th>
            <th class="text-end">{{ larafire_t('Action') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($ips as $ip)
        <tr>
            <td class="text-muted small">{{ $ip->id }}</td>
            <td class="font-monospace">{{ $ip->ip }}</td>
            <td>
                @if ($ip->type === 'whitelist')
                    <span class="badge bg-success">{{ larafire_t('Whitelist') }}</span>
                @else
                    <span class="badge bg-danger">{{ larafire_t('Blacklist') }}</span>
                @endif
            </td>
            <td>{{ $ip->reason }}</td>
            <td class="small text-muted">
                @if ($ip->blocked_until)
                    {{ $ip->blocked_until->format('Y-m-d H:i') }}
                    @if ($ip->isExpired())
                        <span class="badge bg-secondary ms-1" title="{{ $ip->type === 'whitelist' ? 'No longer whitelisted: checked like any visitor' : 'No longer blocked' }}">{{ larafire_t('Expired') }}</span>
                    @endif
                @else
                    {{ $ip->type === 'whitelist' ? 'Always' : 'Permanent' }}
                @endif
            </td>
            <td class="small">
                {{ $ip->is_manual ? 'Manual' : 'Auto' }}
                @if ($ip->creator)
                    <span class="text-muted">({{ $ip->creator->name ?? $ip->creator->email ?? ('#'.$ip->creator->getKey()) }})</span>
                @endif
            </td>
            <td class="text-end">
                <x-dropdown-menu>
                    <x-dropdown-link :url="route('admin.firewall.ip-history.index', ['ip' => $ip->ip])">
                        <i class="{{ larafire_icon('ph-clock-counter-clockwise') }} me-2"></i> {{ larafire_t('History') }}
                    </x-dropdown-link>
                    @can('Edit Firewall IP')
                    <x-dropdown-link :url="route('admin.firewall.ips.edit', $ip)">
                        <i class="{{ larafire_icon('ph-pencil-simple') }} me-2"></i> {{ larafire_t('Edit') }}
                    </x-dropdown-link>
                    @endcan
                    @can('Delete Firewall IP')
                    <button type="button" class="dropdown-item text-danger swal-delete"
                        data-url="{{ route('admin.firewall.ips.destroy', $ip) }}"
                        data-text="{{ larafire_t('Delete this firewall IP entry? It is kept in the IP history.') }}">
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
