@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.ips.index') }}" class="breadcrumb-item">{{ __('firewall::menu.firewall_ips') }}</a>
<span class="breadcrumb-item active">Add IP</span>
@endsection

@section('content')
{{ \Larafire\Support\Form::open(['route' => 'admin.firewall.ips.store', 'method' => 'post']) }}

    <x-page-header
        title="Add Firewall IP"
        subtitle="Manually whitelist or blacklist an IP address"
        icon="ph ph-globe-hemisphere-west"
        :back-url="route('admin.firewall.ips.index')"
        :back-label="__('firewall::ui.back_to_list')" />

    <x-form-section title="IP details" icon="ph ph-shield-checkered">
        <div class="{{ larafire_grid() }}">
            <div class="{{ larafire_col(6) }}">
                {!! \Larafire\Support\Form::label('ip', 'IP address <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
                {!! \Larafire\Support\Form::text('ip', old('ip'), ['class' => 'form-control form-control-sm', 'placeholder' => '203.0.113.10', 'required']) !!}
            </div>
            <div class="{{ larafire_col(6) }}">
                {!! \Larafire\Support\Form::label('type', 'Type <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
                {!! \Larafire\Support\Form::select('type', ['blacklist' => 'Blacklist', 'whitelist' => 'Whitelist'], old('type', 'blacklist'), ['class' => 'form-control form-control-sm select', 'required']) !!}
            </div>
            <div class="{{ larafire_col(6) }}">
                {!! \Larafire\Support\Form::label('blocked_until', 'Blocked until', ['class' => 'form-label fw-semibold fs-sm']) !!}
                {!! \Larafire\Support\Form::datetimeLocal('blocked_until', old('blocked_until'), ['class' => 'form-control form-control-sm']) !!}
                <div class="form-text">Optional. Leave empty for permanent blacklist. Ignored for whitelist.</div>
            </div>
            <div class="{{ larafire_col(12) }}">
                {!! \Larafire\Support\Form::label('reason', 'Reason', ['class' => 'form-label fw-semibold fs-sm']) !!}
                {!! \Larafire\Support\Form::text('reason', old('reason'), ['class' => 'form-control form-control-sm', 'placeholder' => 'Why this IP was listed']) !!}
            </div>
        </div>
    </x-form-section>

    <div class="d-flex justify-content-between align-items-center">
        <a href="{{ route('admin.firewall.ips.index') }}" class="btn btn-outline-secondary">
            <i class="{{ larafire_icon('ph-x') }} me-1"></i>{{ __('firewall::ui.cancel') }}
        </a>
        <x-primary-button class="px-5">
            <i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i> Save
        </x-primary-button>
    </div>

{!! \Larafire\Support\Form::close() !!}
@endsection
