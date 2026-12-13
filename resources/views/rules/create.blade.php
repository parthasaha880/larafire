@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.rules.index') }}" class="breadcrumb-item">{{ larafire_t('Rules') }}</a>
<span class="breadcrumb-item active">{{ larafire_t('Add rule') }}</span>
@endsection

@section('content')
{{ \Larafire\Support\Form::open(['route' => 'admin.firewall.rules.store', 'method' => 'post']) }}

    <x-page-header
        :title="larafire_t('Add Firewall Rule')"
        :subtitle="larafire_t('Custom detection pattern used by the WAF middleware')"
        icon="ph ph-shield-plus"
        :back-url="route('admin.firewall.rules.index')"
        :back-label="larafire_t('Back to list')" />

    @include('firewall::rules._form')

    <div class="d-flex justify-content-between align-items-center">
        <a href="{{ route('admin.firewall.rules.index') }}" class="btn btn-outline-secondary">
            <i class="{{ larafire_icon('ph-x') }} me-1"></i>{{ larafire_t('Cancel') }}
        </a>
        <x-primary-button class="px-5">
            <i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i> {{ larafire_t('Save rule') }}
        </x-primary-button>
    </div>

{!! \Larafire\Support\Form::close() !!}
@endsection
