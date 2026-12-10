@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.logs.index') }}" class="breadcrumb-item">{{ __('firewall::menu.firewall_logs') }}</a>
<span class="breadcrumb-item active">#{{ $log->id }}</span>
@endsection

@section('content')
<x-page-header
    title="Firewall Log #{{ $log->id }}"
    subtitle="Blocked request details"
    icon="ph ph-list-bullets"
    :back-url="route('admin.firewall.logs.index')"
    :back-label="__('firewall::ui.back_to_list')" />

<div class="{{ larafire_grid() }}">
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card">
            <div class="card-header py-2 fw-semibold">Request</div>
            <div class="card-body">
                <dl class="row mb-0 fs-sm">
                    <dt class="col-sm-4 text-muted">Time</dt>
                    <dd class="col-sm-8">{{ $log->created_at }}</dd>
                    <dt class="col-sm-4 text-muted">IP</dt>
                    <dd class="col-sm-8 font-monospace">{{ $log->ip }}</dd>
                    <dt class="col-sm-4 text-muted">Rule</dt>
                    <dd class="col-sm-8">{{ $ruleLabel }}</dd>
                    <dt class="col-sm-4 text-muted">Level</dt>
                    <dd class="col-sm-8">{{ $log->level }}</dd>
                    <dt class="col-sm-4 text-muted">Method</dt>
                    <dd class="col-sm-8">{{ $log->method }}</dd>
                    <dt class="col-sm-4 text-muted">Response</dt>
                    <dd class="col-sm-8">{{ $log->response_code }}</dd>
                    <dt class="col-sm-4 text-muted">User</dt>
                    <dd class="col-sm-8">{{ $log->user?->name ?? '—' }}</dd>
                    <dt class="col-sm-4 text-muted">URL</dt>
                    <dd class="col-sm-8 text-break">{{ $log->url }}</dd>
                    <dt class="col-sm-4 text-muted">User agent</dt>
                    <dd class="col-sm-8 text-break">{{ $log->user_agent }}</dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card mb-3">
            <div class="card-header py-2 fw-semibold">Payload</div>
            <div class="card-body">
                <pre class="bg-body-tertiary p-3 rounded small mb-0" style="max-height:280px;overflow:auto;">{{ json_encode($log->request, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>
        </div>
        <div class="card">
            <div class="card-header py-2 fw-semibold">Headers</div>
            <div class="card-body">
                <pre class="bg-body-tertiary p-3 rounded small mb-0" style="max-height:280px;overflow:auto;">{{ json_encode($log->headers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>
        </div>
    </div>
</div>
@endsection
