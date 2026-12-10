@props(['text' => '', 'limit' => 40])
@php
    $value = (string) $text;
    $short = \Illuminate\Support\Str::limit($value, (int) $limit);
@endphp
<span title="{{ $value }}">{{ $short }}</span>
