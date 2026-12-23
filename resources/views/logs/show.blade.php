@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.logs.index') }}" class="breadcrumb-item">{{ larafire_t('Attack logs') }}</a>
<span class="breadcrumb-item active">#{{ $log->id }}</span>
@endsection

@section('content')
<x-page-header
    title="Firewall Log #{{ $log->id }}"
    :subtitle="larafire_t('Blocked request details')"
    icon="ph ph-list-bullets"
    :back-url="route('admin.firewall.logs.index')"
    :back-label="larafire_t('Back to list')" />

@if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

@if ($incidents)
<div class="{{ larafire_grid() }} mb-3">
    <div class="{{ larafire_col(12, $canManage ? 6 : 12) }}">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-warning-octagon" size="sm" tone="danger" />
                <h2 class="card-title mb-0">{{ larafire_t('Incident') }}</h2>
                <span class="ms-auto">@include('firewall::logs._status-badge', ['status' => $log->incidentStatus()])</span>
            </div>
            <div class="card-body">
                @if ($log->status_at)
                    <div class="small text-muted mb-2">
                        {{ larafire_t('Last changed :time by :user', ['time' => $log->status_at->format('Y-m-d H:i'), 'user' => $statusUser?->name ?? $statusUser?->email ?? '—']) }}
                    </div>
                @endif
                @if ($log->status_note)
                    <div class="border rounded p-2 small mb-3 text-break">{{ $log->status_note }}</div>
                @endif
                @if ($rule)
                    <div class="small mb-3">{{ larafire_t('Matched rule') }}:
                        <a href="{{ route('admin.firewall.rules.edit', $rule) }}">#{{ $rule->id }} {{ $rule->name }}</a>
                    </div>
                @endif
                @if ($canManage)
                    <form method="POST" action="{{ route('admin.firewall.logs.status', $log) }}" class="d-flex flex-column gap-2">
                        @csrf
                        <div class="d-flex flex-wrap gap-2">
                            @foreach (\Larafire\Models\FirewallLog::statusLabels() as $lfValue => $lfLabel)
                                @continue($lfValue === 'false_positive')
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="status" id="lf_status_{{ $lfValue }}" value="{{ $lfValue }}" @checked($log->incidentStatus() === $lfValue)>
                                    <label class="form-check-label small" for="lf_status_{{ $lfValue }}">{{ $lfLabel }}</label>
                                </div>
                            @endforeach
                        </div>
                        <textarea name="note" rows="2" class="form-control form-control-sm" placeholder="{{ larafire_t('Note (optional)') }}">{{ old('note') }}</textarea>
                        <div><button type="submit" class="btn btn-sm btn-primary">{{ larafire_t('Save status') }}</button></div>
                    </form>
                @endif
            </div>
        </div>
    </div>
    @if ($canManage && $log->incidentStatus() !== 'false_positive')
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-check-square-offset" size="sm" tone="success" />
                <h2 class="card-title mb-0">{{ larafire_t('False positive?') }}</h2>
            </div>
            <div class="card-body">
                <p class="small text-muted">{{ larafire_t('If this was a real visitor, mark it and let LaraFire add an exception so the same check stops refusing it. The exception is a custom Allow rule you can edit or remove on the Rules page.') }}</p>
                <form method="POST" action="{{ route('admin.firewall.logs.false-positive', $log) }}" class="d-flex flex-column gap-2">
                    @csrf
                    @php $lfPath = '/'.ltrim((string) (parse_url((string) $log->url, PHP_URL_PATH) ?? '/'), '/'); @endphp
                    @if ($log->middleware && ($log->middleware !== 'custom' || $log->customRuleIds() !== []))
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="exception" value="path" id="lf_ex_path" checked>
                            <label class="form-check-label small" for="lf_ex_path">{!! larafire_t('Skip :check on :path', ['check' => '<strong>'.e($ruleLabel).'</strong>', 'path' => '<code>'.e($lfPath).'</code>']) !!}</label>
                        </div>
                        @if ($params !== [] && $log->middleware !== 'custom')
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="exception" value="param" id="lf_ex_param">
                                <label class="form-check-label small" for="lf_ex_param">{!! larafire_t('Leave one input out of :check on :path', ['check' => '<strong>'.e($ruleLabel).'</strong>', 'path' => '<code>'.e($lfPath).'</code>']) !!}</label>
                                <select name="param" class="form-control form-control-sm select mt-1 w-auto" aria-label="{{ larafire_t('Input') }}">
                                    @foreach ($params as $lfParam)
                                        <option value="{{ $lfParam }}">{{ $lfParam }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="exception" value="ip" id="lf_ex_ip">
                            <label class="form-check-label small" for="lf_ex_ip">{!! larafire_t('Skip :check for the IP :ip', ['check' => '<strong>'.e($ruleLabel).'</strong>', 'ip' => '<code>'.e((string) $log->ip).'</code>']) !!}</label>
                        </div>
                    @endif
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="exception" value="none" id="lf_ex_none" @checked(! $log->middleware || ($log->middleware === 'custom' && $log->customRuleIds() === []))>
                        <label class="form-check-label small" for="lf_ex_none">{{ larafire_t('Only mark it, no exception') }}</label>
                    </div>
                    <textarea name="note" rows="2" class="form-control form-control-sm" placeholder="{{ larafire_t('Note (optional)') }}"></textarea>
                    <div><button type="submit" class="btn btn-sm btn-success"><i class="{{ larafire_icon('ph-check') }} me-1"></i>{{ larafire_t('Mark as false positive') }}</button></div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>
@endif

<div class="{{ larafire_grid() }}">
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card">
            <div class="card-header d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-info" size="sm" />
                <h2 class="card-title mb-0">{{ larafire_t('Request') }}</h2>
            </div>
            <div class="card-body">
                <div class="d-flex flex-column gap-3 small">
                    @foreach ([
                        'Time' => $log->created_at,
                        'IP' => $log->ip,
                        'Rule' => $ruleLabel,
                        'Level' => $log->level,
                        'Method' => $log->method,
                        'Response' => $log->response_code,
                        'User' => $log->user?->name ?? '—',
                        'URL' => $log->url,
                        'User agent' => $log->user_agent,
                    ] + (is_array($log->request) && ! empty($log->request['_detail']) ? ['Finding' => (string) $log->request['_detail']] : [])
                      + ($log->getAttribute('tenant_id') !== null ? ['Tenant' => (string) $log->getAttribute('tenant_id')] : []) as $label => $value)
                        <div class="d-flex flex-wrap gap-2">
                            <div class="text-muted" style="min-width:7rem;">{{ larafire_t($label) }}</div>
                            <div @class(['text-break flex-grow-1', 'font-monospace' => $label === 'IP'])>{{ $value }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-brackets-curly" size="sm" tone="warning" />
                <h2 class="card-title mb-0">{{ larafire_t('Payload') }}</h2>
            </div>
            <div class="card-body">
                <pre class="bg-body-tertiary p-3 rounded small mb-0" style="max-height:280px;overflow:auto;">{{ json_encode($log->request, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>
        </div>
        <div class="card">
            <div class="card-header d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-list-dashes" size="sm" tone="info" />
                <h2 class="card-title mb-0">{{ larafire_t('Headers') }}</h2>
            </div>
            <div class="card-body">
                <pre class="bg-body-tertiary p-3 rounded small mb-0" style="max-height:280px;overflow:auto;">{{ json_encode($log->headers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>
        </div>
    </div>
</div>

@if ($related->isNotEmpty())
<div class="card mt-3">
    <div class="card-header d-flex align-items-center gap-2">
        <x-firewall::icon-tile icon="ph-clock-counter-clockwise" size="sm" tone="info" />
        <h2 class="card-title mb-0">{{ larafire_t('Recent activity of this IP') }}</h2>
        <a href="{{ route('admin.firewall.logs.index', ['ip' => $log->ip]) }}" class="btn btn-sm btn-light border ms-auto">{{ larafire_t('All entries') }}</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <tbody>
                @foreach ($related as $entry)
                    <tr>
                        <td class="small text-muted text-nowrap"><a href="{{ route('admin.firewall.logs.show', $entry) }}">#{{ $entry->id }}</a> · {{ $entry->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td><span class="badge bg-primary-subtle text-primary">{{ $ruleLabels[$entry->middleware] ?? strtoupper((string) $entry->middleware) }}</span></td>
                        <td><x-firewall::level-badge :level="$entry->level" /></td>
                        <td class="small text-break">{{ $entry->method }} {{ \Illuminate\Support\Str::limit((string) $entry->url, 80) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
