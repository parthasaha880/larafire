@props([
    'icon' => 'ph-shield-checkered',
    'tone' => 'primary', // primary|success|warning|danger|info|secondary
    'size' => 'md', // sm|md|lg
])

@php
    // Use semantic color utilities only — host themes map these to brand colors.
    $toneClass = match ($tone) {
        'success' => 'text-success bg-success bg-opacity-10',
        'warning' => 'text-warning bg-warning bg-opacity-10',
        'danger' => 'text-danger bg-danger bg-opacity-10',
        'info' => 'text-info bg-info bg-opacity-10',
        'secondary' => 'text-muted bg-secondary bg-opacity-10',
        default => 'text-primary bg-primary bg-opacity-10',
    };

    $sizeClass = match ($size) {
        'sm' => 'larafire-icon-tile-sm',
        'lg' => 'larafire-icon-tile-lg',
        default => 'larafire-icon-tile-md',
    };
@endphp

{{--
  Neutral icon tile. Prefer host CSS variables when present:
  --bs-primary / --fd-accent fall back to currentColor + opacity backgrounds.
--}}
<span {{ $attributes->class([
    'larafire-icon-tile rounded d-inline-flex align-items-center justify-content-center flex-shrink-0',
    $sizeClass,
    $toneClass,
]) }}
    style="width:var(--larafire-icon-{{ $size }}, {{ $size === 'sm' ? '1.75rem' : ($size === 'lg' ? '2.75rem' : '2rem') }});height:var(--larafire-icon-{{ $size }}, {{ $size === 'sm' ? '1.75rem' : ($size === 'lg' ? '2.75rem' : '2rem') }});"
    role="presentation">
    <i class="{{ larafire_icon($icon) }}"></i>
</span>
