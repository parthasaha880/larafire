@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ larafire_t('Audit log') }}</span>
@endsection

@section('content')
<x-firewall::brand-header
    :title="larafire_t('Audit log')"
    :subtitle="larafire_t('Every change to rules, settings, IP lists, incidents and lockdown, by whom and when')">
    <x-slot name="actions">
        @if ($ready)
            <a href="{{ request()->fullUrlWithQuery(['verify' => 1]) }}" class="btn btn-sm btn-light">
                <i class="{{ larafire_icon('ph-check-circle') }}"></i>{{ larafire_t('Verify integrity') }}
            </a>
        @endif
    </x-slot>
</x-firewall::brand-header>

@unless ($ready)
    <div class="alert alert-warning">{{ larafire_t('Run php artisan migrate to start the audit log.') }}</div>
@else
    @if ($verify !== null)
        @if ($verify['ok'])
            <div class="alert alert-success">
                <i class="{{ larafire_icon('ph-check-circle') }} me-1"></i>
                {{ larafire_t('Intact: :count entries checked; none was changed, added or removed.', ['count' => locale_number($verify['checked'])]) }}
            </div>
        @else
            <div class="alert alert-danger">
                <i class="{{ larafire_icon('ph-warning') }} me-1"></i>
                {{ larafire_t('Broken at entry #:id. Someone changed the audit table directly in the database. Entries before it are intact.', ['id' => $verify['broken_at']]) }}
            </div>
        @endif
    @endif

    <x-search-card>
        <div class="{{ larafire_col(4) }}">
            <label class="form-label fs-sm" for="lf_audit_search">{{ larafire_t('Search') }}</label>
            <input type="text" name="search" id="lf_audit_search" value="{{ request('search') }}" class="form-control form-control-sm">
        </div>
        <div class="{{ larafire_col(3) }}">
            <label class="form-label fs-sm" for="lf_audit_action">{{ larafire_t('Area') }}</label>
            <select name="action" id="lf_audit_action" class="form-control form-control-sm select">
                <option value="">{{ larafire_t('All') }}</option>
                @foreach ($actions as $lfAction)
                    <option value="{{ $lfAction }}" @selected(request('action') === $lfAction)>{{ $lfAction }}</option>
                @endforeach
            </select>
        </div>
        <div class="{{ larafire_col(3) }}">
            <label class="form-label fs-sm" for="lf_audit_user">{{ larafire_t('By') }}</label>
            <input type="text" name="user" id="lf_audit_user" value="{{ request('user') }}" class="form-control form-control-sm">
        </div>
    </x-search-card>

    <x-table-view-pagination :title="larafire_t('Changes')" :data="$entries">
        <thead>
            <tr>
                <th>#</th>
                <th>{{ larafire_t('Time') }}</th>
                <th>{{ larafire_t('By') }}</th>
                <th>{{ larafire_t('Action') }}</th>
                <th>{{ larafire_t('Summary') }}</th>
                <th class="text-end">{{ larafire_t('Details') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($entries as $entry)
                @php [$lfWas, $lfNow] = \Larafire\Models\FirewallAuditLog::diff((array) $entry->before, (array) $entry->after); @endphp
                <tr>
                    <td class="small text-muted">{{ $entry->id }}</td>
                    <td class="small text-nowrap text-muted">{{ $entry->created_at?->format('Y-m-d H:i:s') }}</td>
                    <td class="small">{{ $entry->user_name ?? '—' }}@if ($entry->ip)<div class="text-muted font-monospace">{{ $entry->ip }}</div>@endif</td>
                    <td><span class="badge bg-secondary-subtle text-secondary border">{{ $entry->action }}</span></td>
                    <td class="small text-break">
                        @if ($entry->subject_type === 'rule' && $entry->subject_id && $entry->action !== 'rule.deleted')
                            <a href="{{ route('admin.firewall.rules.edit', $entry->subject_id) }}">{{ $entry->summary }}</a>
                        @elseif ($entry->subject_type === 'log' && $entry->subject_id)
                            <a href="{{ route('admin.firewall.logs.show', $entry->subject_id) }}">{{ $entry->summary }}</a>
                        @else
                            {{ $entry->summary }}
                        @endif
                    </td>
                    <td class="text-end">
                        @if ($lfNow !== [] || $lfWas !== [])
                            <details>
                                <summary class="small text-primary" style="cursor:pointer">{{ larafire_t(':count changed', ['count' => count(array_unique(array_merge(array_keys($lfWas), array_keys($lfNow))))]) }}</summary>
                                <table class="table table-sm small text-start mt-2 mb-0">
                                    @foreach (array_unique(array_merge(array_keys($lfWas), array_keys($lfNow))) as $lfKey)
                                        <tr>
                                            <td class="fw-semibold">{{ $lfKey }}</td>
                                            <td class="text-danger text-break"><code>{{ \Illuminate\Support\Str::limit(is_scalar($lfWas[$lfKey] ?? null) || ($lfWas[$lfKey] ?? null) === null ? var_export($lfWas[$lfKey] ?? null, true) : json_encode($lfWas[$lfKey], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 160) }}</code></td>
                                            <td class="text-success text-break"><code>{{ \Illuminate\Support\Str::limit(is_scalar($lfNow[$lfKey] ?? null) || ($lfNow[$lfKey] ?? null) === null ? var_export($lfNow[$lfKey] ?? null, true) : json_encode($lfNow[$lfKey], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 160) }}</code></td>
                                        </tr>
                                    @endforeach
                                </table>
                            </details>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-table-view-pagination>

    <p class="text-muted small mt-2">{{ larafire_t('Each entry is signed together with the one before it, so a change made directly in the database shows up when you verify. From the command line: php artisan larafire:audit --verify') }}</p>
@endunless
@endsection
