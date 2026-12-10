@props([
    'icon' => 'ph-shield-checkered',
    'tone' => 'primary', // primary|success|warning|danger|info|secondary
    'size' => 'md', // sm|md|lg
])

@php
    $toneClass = match ($tone) {
        'success' => 'text-success bg-success bg-opacity-10',
        'warning' => 'text-warning bg-warning bg-opacity-10',
        'danger' => 'text-danger bg-danger bg-opacity-10',
        'info' => 'text-info bg-info bg-opacity-10',
        'secondary' => 'text-muted bg-secondary bg-opacity-10',
        default => 'text-primary bg-primary bg-opacity-10',
    };

    $sizeStyle = match ($size) {
        'sm' => 'width:1.75rem;height:1.75rem;font-size:.85rem;',
        'lg' => 'width:2.75rem;height:2.75rem;font-size:1.25rem;',
        default => 'width:2rem;height:2rem;font-size:1rem;',
    };
@endphp

<span {{ $attributes->class([
    'larafire-icon-tile rounded d-inline-flex align-items-center justify-content-center flex-shrink-0',
    $toneClass,
]) }} style="{{ $sizeStyle }}" role="presentation">
    <i class="{{ larafire_icon($icon) }}"></i>
</span>
