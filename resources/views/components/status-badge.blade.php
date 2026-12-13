@props([
    'active' => true,
    'activeLabel' => null,
    'inactiveLabel' => null,
])

@php
    $activeLabel ??= larafire_t('Enabled');
    $inactiveLabel ??= larafire_t('Disabled');
@endphp

{{-- Universal fallback (host Foundation owns unprefixed x-status-badge when present). --}}
<span {{ $attributes->class([
    'badge border',
    'bg-success-subtle text-success border-success-subtle' => (bool) $active,
    'bg-secondary-subtle text-secondary' => ! (bool) $active,
]) }}>
    {{ $active ? $activeLabel : $inactiveLabel }}
</span>
