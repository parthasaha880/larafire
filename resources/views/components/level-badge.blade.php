@props([
    'level' => 'medium',
])

@php
    $tone = strtolower((string) $level);
    if (! in_array($tone, ['high', 'medium', 'low', 'critical'], true)) {
        $tone = 'medium';
    }
    $label = $tone === 'critical' ? 'Critical' : ucfirst($tone);
@endphp

<span {{ $attributes->class(['badge', larafire_level_badge_class($tone)]) }}>
    {{ $label }}
</span>
