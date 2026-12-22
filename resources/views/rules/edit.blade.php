@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.rules.index') }}" class="breadcrumb-item">{{ larafire_t('Rules') }}</a>
<span class="breadcrumb-item active">{{ larafire_t('Edit rule') }}</span>
@endsection

@section('content')
{{ \Larafire\Support\Form::model($rule, ['route' => ['admin.firewall.rules.update', $rule], 'method' => 'put']) }}

    <x-page-header
        :title="larafire_t('Edit Firewall Rule')"
        :subtitle="larafire_t('Update detection pattern and matching behavior')"
        icon="ph ph-shield-plus"
        :back-url="route('admin.firewall.rules.index')"
        :back-label="larafire_t('Back to list')" />

    @include('firewall::rules._form')

    <div class="d-flex justify-content-between align-items-center">
        <a href="{{ route('admin.firewall.rules.index') }}" class="btn btn-outline-secondary">
            <i class="{{ larafire_icon('ph-x') }} me-1"></i>{{ larafire_t('Cancel') }}
        </a>
        <x-primary-button class="px-5">
            <i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i> {{ larafire_t('Update rule') }}
        </x-primary-button>
    </div>

{!! \Larafire\Support\Form::close() !!}

@if (isset($history) && $history->isNotEmpty())
<div class="card mt-4">
    <div class="card-header d-flex align-items-center gap-2">
        <x-firewall::icon-tile icon="ph-clock-counter-clockwise" size="sm" tone="info" />
        <h2 class="card-title mb-0">{{ larafire_t('Version history') }}</h2>
        @if ($rule->hits ?? 0)
            <span class="badge bg-secondary-subtle text-secondary border ms-auto">{{ larafire_t(':count hits', ['count' => locale_number((int) $rule->hits)]) }}@if ($rule->last_hit_at) · {{ larafire_t('last :time', ['time' => $rule->last_hit_at->diffForHumans()]) }}@endif</span>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>{{ larafire_t('Time') }}</th>
                    <th>{{ larafire_t('By') }}</th>
                    <th>{{ larafire_t('Change') }}</th>
                    <th class="text-end">{{ larafire_t('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($history as $entry)
                    @php
                        [$was, $now] = \Larafire\Models\FirewallAuditLog::diff((array) $entry->before, (array) $entry->after);
                    @endphp
                    <tr>
                        <td class="small text-nowrap text-muted">{{ $entry->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td class="small">{{ $entry->user_name ?? '—' }}</td>
                        <td class="small">
                            @if ($entry->action === 'rule.created')
                                {{ larafire_t('Created') }}
                            @else
                                @foreach (array_keys($now) as $field)
                                    <span class="badge bg-light text-body border me-1">{{ $field }}</span>
                                @endforeach
                            @endif
                        </td>
                        <td class="text-end">
                            @if (is_array($entry->after) && ! $loop->first)
                                <form method="POST" action="{{ route('admin.firewall.rules.restore', [$rule, $entry]) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-light border">
                                        <i class="{{ larafire_icon('ph-arrow-counter-clockwise') }} me-1"></i>{{ larafire_t('Restore this version') }}
                                    </button>
                                </form>
                            @elseif ($loop->first)
                                <span class="badge bg-success-subtle text-success border border-success-subtle">{{ larafire_t('Current') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
