@props([
    'title' => '',
    'subtitle' => null,
    'icon' => 'ph-shield-checkered',
    'backUrl' => null,
    'backLabel' => null,
])

@php
    $icon = larafire_icon($icon);
@endphp

{{-- Standalone fallback. Foundation hosts use their own x-page-header instead. --}}
<div {{ $attributes->class([
    'larafire-page-header d-flex flex flex-wrap align-items-start items-start justify-content-between gap-3 mb-4',
]) }}>
    <div class="d-flex flex align-items-start items-start gap-3 min-w-0">
        @if ($icon)
            <x-firewall::icon-tile :icon="$icon" size="lg" />
        @endif
        <div class="min-w-0">
            <h1 class="h4 mb-1 fw-semibold">{{ $title }}</h1>
            @if ($subtitle)
                <p class="text-muted mb-0 small">{{ $subtitle }}</p>
            @endif
            @if ($backUrl)
                <a href="{{ $backUrl }}" class="small text-decoration-none mt-1 d-inline-block">
                    ← {{ $backLabel ?? __('firewall::ui.back_to_list') }}
                </a>
            @endif
        </div>
    </div>
    @isset($actions)
        <div class="{{ larafire_actions() }}">{{ $actions }}</div>
    @endisset
</div>
