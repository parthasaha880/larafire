@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.ips.index') }}" class="breadcrumb-item">{{ larafire_t('IP lists') }}</a>
<span class="breadcrumb-item active">{{ larafire_t('Add IP') }}</span>
@endsection

@section('content')
{{ \Larafire\Support\Form::open(['route' => 'admin.firewall.ips.store', 'method' => 'post']) }}

    <x-page-header
        :title="larafire_t('Add Firewall IP')"
        :subtitle="larafire_t('Manually whitelist or blacklist an IP address')"
        icon="ph ph-globe-hemisphere-west"
        :back-url="route('admin.firewall.ips.index')"
        :back-label="larafire_t('Back to list')" />

    <x-form-section :title="larafire_t('IP details')" icon="ph ph-shield-checkered">
        <div class="{{ larafire_grid() }}">
            <div class="{{ larafire_col(6) }}">
                {!! \Larafire\Support\Form::label('ip', larafire_t('IP address').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
                {!! \Larafire\Support\Form::text('ip', old('ip'), ['class' => 'form-control form-control-sm', 'placeholder' => '203.0.113.10', 'required']) !!}
                <div class="form-text">{{ larafire_t('One address, or a whole range such as 203.0.113.0/24.') }}</div>
            </div>
            <div class="{{ larafire_col(6) }}">
                {!! \Larafire\Support\Form::label('type', larafire_t('Type').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
                {!! \Larafire\Support\Form::select('type', ['blacklist' => larafire_t('Blacklist'), 'whitelist' => larafire_t('Whitelist')], old('type', 'blacklist'), ['class' => 'form-control form-control-sm select', 'required']) !!}
            </div>
            @include('firewall::ips._until-field', ['value' => old('blocked_until'), 'type' => old('type', 'blacklist')])
            <div class="{{ larafire_col(12) }}">
                {!! \Larafire\Support\Form::label('reason', larafire_t('Reason'), ['class' => 'form-label fw-semibold fs-sm']) !!}
                {!! \Larafire\Support\Form::text('reason', old('reason'), ['class' => 'form-control form-control-sm', 'placeholder' => larafire_t('Why this IP was listed')]) !!}
            </div>
        </div>
    </x-form-section>

    <div class="d-flex justify-content-between align-items-center">
        <a href="{{ route('admin.firewall.ips.index') }}" class="btn btn-outline-secondary">
            <i class="{{ larafire_icon('ph-x') }} me-1"></i>{{ larafire_t('Cancel') }}
        </a>
        <x-primary-button class="px-5">
            <i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i> {{ larafire_t('Save') }}
        </x-primary-button>
    </div>

{!! \Larafire\Support\Form::close() !!}
@endsection
