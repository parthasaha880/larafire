@props([
    'icon' => 'ph-shield-checkered',
    'tone' => 'primary', // primary|success|warning|danger|info|secondary
    'size' => 'md', // sm|md|lg
])

@php
    $iconClass = larafire_icon($icon);

    // Soft tint via RGB triplets — works on Bootstrap, Foundation, and Tailwind hosts.
    // Do NOT use bg-*-opacity utilities (Bootstrap-only; solid bg + matching text hides glyphs).
    $tileRgb = match ($tone) {
        'success' => 'var(--fd-chart-3-rgb, var(--bs-success-rgb, 25, 135, 84))',
        'warning' => 'var(--fd-chart-4-rgb, var(--bs-warning-rgb, 255, 193, 7))',
        'danger' => 'var(--fd-danger-rgb, var(--bs-danger-rgb, 220, 53, 69))',
        'info' => 'var(--fd-chart-1-rgb, var(--bs-info-rgb, 13, 202, 240))',
        'secondary' => '113, 113, 122',
        default => 'var(--fd-accent-rgb, var(--bs-primary-rgb, 99, 102, 241))',
    };

    [$box, $font] = match ($size) {
        'sm' => ['1.75rem', '.9375rem'],
        'lg' => ['2.75rem', '1.375rem'],
        default => ['2.25rem', '1.125rem'],
    };

    $style = implode(';', array_filter([
        "width:var(--larafire-icon-{$size}, {$box})",
        "height:var(--larafire-icon-{$size}, {$box})",
        "font-size:{$font}",
        "background:rgba({$tileRgb},.12)",
        "color:rgb({$tileRgb})",
        $attributes->get('style'),
    ]));
@endphp

<span {{ $attributes->except('style')->class([
    'larafire-icon-tile rounded d-inline-flex align-items-center justify-content-center flex-shrink-0',
    "larafire-icon-tile-{$size}",
])->merge(['style' => $style]) }}
    role="presentation">
    <i class="{{ $iconClass }}" aria-hidden="true"></i>
</span>
