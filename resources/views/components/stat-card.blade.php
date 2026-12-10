@props([
    'label' => '',
    'value' => '',
    'icon' => 'ph ph-chart-bar',
    'color' => 'primary',
    'href' => null,
    'change' => null,
    'changeUp' => true,
    'caption' => null,
    'series' => null,
    'hero' => false,
])

@php
    $icon = larafire_icon($icon);
@endphp

<div class="card h-100 {{ $hero ? 'border-primary' : '' }}">
    <div class="card-body">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
            <span class="text-muted small text-uppercase fw-semibold">{{ $label }}</span>
            <x-firewall::icon-tile :icon="$icon" :tone="$color" size="sm" />
        </div>
        <div class="fs-3 fw-bold lh-1 mb-1">
            @if ($href)
                <a href="{{ $href }}" class="text-decoration-none text-body stretched-link">{{ $value }}</a>
            @else
                {{ $value }}
            @endif
        </div>
        @if ($change !== null || $caption)
            <div class="small text-muted">
                @if ($change !== null)
                    <span class="{{ $changeUp ? 'text-success' : 'text-danger' }} fw-semibold">{{ $change }}</span>
                @endif
                @if ($caption)
                    {{ $caption }}
                @endif
            </div>
        @endif
    </div>
</div>
