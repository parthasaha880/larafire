@props([
    'title' => '',
    'subtitle' => null,
])

{{-- Page header with the LaraFire logo in front of the title: [LaraFire logo] Rules --}}
<div {{ $attributes->class(['larafire-brand-header d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4']) }}>
    <div class="d-flex align-items-center gap-3 min-w-0">
        @if ($lfLogo = larafire_logo_src())
            <img src="{{ $lfLogo }}" alt="{{ larafire_t('LaraFire') }}" class="larafire-brand-logo flex-shrink-0" width="200" height="66">
        @endif
        <div class="min-w-0">
            <h1 class="larafire-brand-title mb-0 fw-bold lh-sm">{{ $lfLogo ? '' : 'LaraFire ' }}{{ $title }}</h1>
            @if ($subtitle)
                <div class="text-muted fs-sm mt-1">{{ $subtitle }}</div>
            @endif
        </div>
    </div>
    @isset($actions)
        <div class="{{ larafire_actions() }}">{{ $actions }}</div>
    @endisset
</div>

@once
<style>
    .larafire-brand-header .larafire-brand-logo { height: 44px; width: auto; display: block; }
    .larafire-brand-header .larafire-brand-title { font-size: 1.5rem; line-height: 1.2; }
    @media (max-width: 575.98px) {
        .larafire-brand-header .larafire-brand-logo { height: 34px; }
        .larafire-brand-header .larafire-brand-title { font-size: 1.25rem; }
    }
</style>
@endonce
