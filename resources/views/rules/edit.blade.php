@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.rules.index') }}" class="breadcrumb-item">{{ __('firewall::menu.firewall_rules') }}</a>
<span class="breadcrumb-item active">Edit rule</span>
@endsection

@section('content')
{{ \Larafire\Support\Form::model($rule, ['route' => ['admin.firewall.rules.update', $rule], 'method' => 'put']) }}

    <x-page-header
        title="Edit Firewall Rule"
        subtitle="Update detection pattern and matching behavior"
        icon="ph ph-shield-plus"
        :back-url="route('admin.firewall.rules.index')"
        :back-label="__('firewall::ui.back_to_list')" />

    @include('firewall::rules._form')

    <div class="d-flex justify-content-between align-items-center">
        <a href="{{ route('admin.firewall.rules.index') }}" class="btn btn-outline-secondary">
            <i class="{{ larafire_icon('ph-x') }} me-1"></i>{{ __('firewall::ui.cancel') }}
        </a>
        <x-primary-button class="px-5">
            <i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i> Update rule
        </x-primary-button>
    </div>

{!! \Larafire\Support\Form::close() !!}
@endsection
