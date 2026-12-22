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
                    ] + (is_array($log->request) && ! empty($log->request['_detail']) ? ['Finding' => (string) $log->request['_detail']] : []) as $label => $value)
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
@endsection
