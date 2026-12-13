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
@endsection
