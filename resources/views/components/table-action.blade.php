@props([
    'href' => null,
    'type' => 'button',
    'class' => 'btn-primary',
    'icon' => null,
    'title' => null,
])

@php
    $iconClass = $icon ? larafire_icon($icon) : null;
@endphp

@if ($href)
    <a {{ $attributes->merge([
        'href' => $href,
        'class' => 'btn btn-sm '.$class,
        'title' => $title,
    ]) }}>
        @if ($iconClass)<i class="{{ $iconClass }}" aria-hidden="true"></i>@endif
        {{ $slot->isEmpty() ? $title : $slot }}
    </a>
@else
    <button {{ $attributes->merge([
        'type' => $type,
        'class' => 'btn btn-sm '.$class,
        'title' => $title,
    ]) }}>
        @if ($iconClass)<i class="{{ $iconClass }}" aria-hidden="true"></i>@endif
        {{ $slot->isEmpty() ? $title : $slot }}
    </button>
@endif
