@props([
    'name' => 'circle',
])

{{-- Universal Phosphor glyph: always emits "ph ph-name". --}}
<i {{ $attributes->class([larafire_icon($name)]) }} aria-hidden="true"></i>
