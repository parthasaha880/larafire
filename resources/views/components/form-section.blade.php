@props([
    'title' => '',
    'icon' => 'ph-shield-checkered',
    'tone' => 'primary',
])

@php
    $icon = larafire_icon($icon);
@endphp

<div {{ $attributes->class(['card mb-4']) }}>
    <div class="card-header">
        <div class="card-title d-flex align-items-center gap-2 mb-0 h6">
            <x-firewall::icon-tile :icon="$icon" :tone="$tone" size="sm" />
            <span>{{ $title }}</span>
        </div>
    </div>
    <div class="card-body">
        {{ $slot }}
    </div>
</div>
