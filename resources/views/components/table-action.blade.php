@props([
    'href' => null,
    'type' => 'button',
    'class' => 'btn-primary',
    'icon' => null,
    'title' => null,
])

@if ($href)
    <a {{ $attributes->merge([
        'href' => $href,
        'class' => 'btn btn-sm '.$class,
        'title' => $title,
    ]) }}>
        @if ($icon)<i class="{{ larafire_icon($icon) }}"></i>@endif
        {{ $slot->isEmpty() ? $title : $slot }}
    </a>
@else
    <button {{ $attributes->merge([
        'type' => $type,
        'class' => 'btn btn-sm '.$class,
        'title' => $title,
    ]) }}>
        @if ($icon)<i class="{{ larafire_icon($icon) }}"></i>@endif
        {{ $slot->isEmpty() ? $title : $slot }}
    </button>
@endif
