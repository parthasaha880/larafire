@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.ips.index') }}" class="breadcrumb-item">{{ larafire_t('IP lists') }}</a>
<span class="breadcrumb-item active">{{ larafire_t('IP history') }}</span>
@endsection

@section('content')
@php
    $actionBadges = [
        'created' => ['bg-success', larafire_t('Added')],
        'updated' => ['bg-primary', larafire_t('Edited')],
        'deleted' => ['bg-danger', larafire_t('Deleted')],
        'restored' => ['bg-info', larafire_t('Restored')],
    ];
    $fieldLabels = ['ip' => larafire_t('IP'), 'type' => larafire_t('List'), 'reason' => larafire_t('Reason'), 'blocked_until' => larafire_t('Until'), 'is_manual' => larafire_t('Source')];
    $show = function (string $field, mixed $value): string {
        return match (true) {
            $field === 'is_manual' => $value ? larafire_t('Manual') : larafire_t('Auto'),
            $field === 'type' => larafire_t(ucfirst((string) $value)),
            $field === 'blocked_until' => $value ? (string) $value : larafire_t('Permanent'),
            $value === null || $value === '' => '—',
            default => (string) $value,
        };
    };
@endphp

<x-firewall::brand-header
    :title="larafire_t('IP History')"
    :subtitle="larafire_t('Every change to the IP lists: added, edited and deleted entries. History can\'t be edited or deleted.')">
    <x-slot name="actions">
        <a href="{{ route('admin.firewall.ips.index') }}" class="btn btn-sm btn-light">
            <i class="{{ larafire_icon('ph-globe-hemisphere-west') }}"></i>{{ larafire_t('IP lists') }}
        </a>
    </x-slot>
</x-firewall::brand-header>

<x-search-card>
    <div class="{{ larafire_col(4) }}">
        {!! \Larafire\Support\Form::label('search', larafire_t('IP address'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::text('search', $search, ['class' => 'form-control form-control-sm', 'placeholder' => larafire_t('Full IP, or part of one…')]) !!}
    </div>
    <div class="{{ larafire_col(3) }}">
        {!! \Larafire\Support\Form::label('action', larafire_t('Change'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('action', ['' => larafire_t('All'), 'created' => larafire_t('Added'), 'updated' => larafire_t('Edited'), 'deleted' => larafire_t('Deleted'), 'restored' => larafire_t('Restored')], request('action'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
    <div class="{{ larafire_col(3) }}">
        {!! \Larafire\Support\Form::label('type', larafire_t('List'), ['class' => 'form-label fs-sm']) !!}
        {!! \Larafire\Support\Form::select('type', ['' => larafire_t('All'), 'blacklist' => larafire_t('Blacklist'), 'whitelist' => larafire_t('Whitelist')], request('type'), ['class' => 'form-control form-control-sm select']) !!}
    </div>
</x-search-card>

@if ($current)
    <div class="card mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="font-monospace fw-bold fs-lg">{{ $current['ip'] }}</div>
            @if ($current['whitelisted'])
                <span class="badge bg-success">{{ larafire_t('Whitelisted now') }}</span>
            @elseif ($current['blocked'])
                <span class="badge bg-danger">{{ larafire_t('Blocked now') }}</span>
            @else
                <span class="badge bg-secondary">{{ larafire_t('Not listed now') }}</span>
            @endif
            <span class="text-muted fs-sm">
                {{ larafire_t('Changes: :count', ['count' => locale_number($current['changes'])]) }}
                · {{ larafire_t('Current entries: :count', ['count' => locale_number($current['entries']->count())]) }}
                · {{ larafire_t('Deleted: :count', ['count' => locale_number($current['deleted'])]) }}
            </span>
            @foreach ($current['entries'] as $entry)
                @can('Edit Firewall IP')
                    <a href="{{ route('admin.firewall.ips.edit', $entry) }}" class="btn btn-sm btn-light ms-auto">
                        <i class="{{ larafire_icon('ph-pencil-simple') }}"></i> {{ larafire_t('Edit :type entry', ['type' => larafire_t(ucfirst($entry->type))]) }}
                    </a>
                @endcan
            @endforeach
        </div>
    </div>
@endif

<x-table-view-pagination :title="larafire_t('Changes')" :data="$history">
    <thead>
        <tr>
            <th>{{ larafire_t('When') }}</th>
            <th>{{ larafire_t('IP') }}</th>
            <th>{{ larafire_t('List') }}</th>
            <th>{{ larafire_t('Change') }}</th>
            <th>{{ larafire_t('Details') }}</th>
            <th>{{ larafire_t('By') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($history as $row)
            @php [$badge, $label] = $actionBadges[$row->action] ?? ['bg-secondary', ucfirst($row->action)]; @endphp
            <tr>
                <td class="small text-nowrap">
                    {{ $row->created_at?->format('Y-m-d H:i') }}
                    <div class="text-muted fs-xs">{{ $row->created_at?->diffForHumans() }}</div>
                </td>
                <td class="font-monospace">
                    <a href="{{ route('admin.firewall.ip-history.index', ['ip' => $row->ip]) }}" class="text-decoration-none">{{ $row->ip }}</a>
                </td>
                <td>
                    @if ($row->type === 'whitelist')
                        <span class="badge bg-success">{{ larafire_t('Whitelist') }}</span>
                    @elseif ($row->type === 'blacklist')
                        <span class="badge bg-danger">{{ larafire_t('Blacklist') }}</span>
                    @endif
                </td>
                <td><span class="badge {{ $badge }}">{{ $label }}</span></td>
                <td class="small">
                    @if ($row->action === 'updated')
                        @foreach ((array) $row->changes as $field => $change)
                            <div>
                                <span class="text-muted">{{ $fieldLabels[$field] ?? $field }}:</span>
                                <span class="text-decoration-line-through text-muted">{{ $show($field, $change['old'] ?? null) }}</span>
                                → <span class="fw-semibold">{{ $show($field, $change['new'] ?? null) }}</span>
                            </div>
                        @endforeach
                    @else
                        @php $snap = (array) $row->snapshot; @endphp
                        <div><span class="text-muted">{{ larafire_t('Until:') }}</span> {{ $show('blocked_until', $snap['blocked_until'] ?? null) }}</div>
                        @if (! empty($snap['reason']))
                            <div><span class="text-muted">{{ larafire_t('Reason:') }}</span> {{ $snap['reason'] }}</div>
                        @endif
                    @endif
                </td>
                <td class="small">
                    {{ $row->actorLabel() }}
                    @if ($row->user_ip)
                        <div class="text-muted fs-xs font-monospace">{{ larafire_t('from :ip', ['ip' => $row->user_ip]) }}</div>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="text-center text-muted py-4">
                    {{ $search !== '' ? 'No history for '.$search.'.' : 'No IP list changes recorded yet.' }}
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table-view-pagination>
@endsection
