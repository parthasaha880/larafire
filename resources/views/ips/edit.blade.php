@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.ips.index') }}" class="breadcrumb-item">{{ larafire_t('IP lists') }}</a>
<span class="breadcrumb-item active">{{ larafire_t('Edit IP') }}</span>
@endsection

@section('content')
{{ \Larafire\Support\Form::model($ip, ['route' => ['admin.firewall.ips.update', $ip], 'method' => 'put']) }}

    <x-page-header
        :title="larafire_t('Edit Firewall IP')"
        :subtitle="larafire_t('Update whitelist / blacklist entry')"
        icon="ph ph-globe-hemisphere-west"
        :back-url="route('admin.firewall.ips.index')"
        :back-label="larafire_t('Back to list')" />

    <x-form-section :title="larafire_t('IP details')" icon="ph ph-shield-checkered">
        <div class="{{ larafire_grid() }}">
            <div class="{{ larafire_col(6) }}">
                {!! \Larafire\Support\Form::label('ip', larafire_t('IP address').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
                {!! \Larafire\Support\Form::text('ip', old('ip', $ip->ip), ['class' => 'form-control form-control-sm', 'required']) !!}
            </div>
            <div class="{{ larafire_col(6) }}">
                {!! \Larafire\Support\Form::label('type', larafire_t('Type').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
                {!! \Larafire\Support\Form::select('type', ['blacklist' => larafire_t('Blacklist'), 'whitelist' => larafire_t('Whitelist')], old('type', $ip->type), ['class' => 'form-control form-control-sm select', 'required']) !!}
            </div>
            @include('firewall::ips._until-field', ['value' => old('blocked_until', optional($ip->blocked_until)->format('Y-m-d\TH:i')), 'type' => old('type', $ip->type)])
            <div class="{{ larafire_col(12) }}">
                {!! \Larafire\Support\Form::label('reason', larafire_t('Reason'), ['class' => 'form-label fw-semibold fs-sm']) !!}
                {!! \Larafire\Support\Form::text('reason', old('reason', $ip->reason), ['class' => 'form-control form-control-sm']) !!}
            </div>
        </div>
    </x-form-section>

    <div class="d-flex justify-content-between align-items-center">
        <a href="{{ route('admin.firewall.ips.index') }}" class="btn btn-outline-secondary">
            <i class="{{ larafire_icon('ph-x') }} me-1"></i>{{ larafire_t('Cancel') }}
        </a>
        <x-primary-button class="px-5">
            <i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i> {{ larafire_t('Update') }}
        </x-primary-button>
    </div>

{!! \Larafire\Support\Form::close() !!}
@endsection
