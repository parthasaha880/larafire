@props(['href' => '#', 'icon' => 'ph-plus', 'title' => ''])
<a href="{{ $href }}" {{ $attributes->merge(['class' => 'btn btn-sm btn-primary']) }}>
    <i class="{{ $icon }} me-1"></i>{{ $title }}
</a>
