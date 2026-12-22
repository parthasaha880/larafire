@props([
    'level' => 'medium',
])

@php
    $tone = strtolower((string) $level);
    if (! in_array($tone, ['high', 'medium', 'low', 'critical', 'monitor'], true)) {
        $tone = 'medium';
    }
    $label = larafire_t(ucfirst($tone));
@endphp

<span {{ $attributes->class(['badge', larafire_level_badge_class($tone)]) }}>
    {{ $label }}
</span>
