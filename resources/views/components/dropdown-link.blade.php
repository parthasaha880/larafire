@props(['url' => '#'])
<li>
    <a href="{{ $url }}" {{ $attributes->merge(['class' => 'dropdown-item']) }}>{{ $slot }}</a>
</li>
