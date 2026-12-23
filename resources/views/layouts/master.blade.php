{{--
    Universal layout entry. Resolves to:
      - firewall::layouts.foundation  (Foundation <x-module-layout>)
      - configured host view          (any Blade that @yields content)
      - firewall::layouts.standalone  (self-contained Larafire shell)

    Override with FIREWALL_UI_LAYOUT=auto|standalone|foundation|{view.name}
--}}
@php
    $lfUi = app(\Larafire\Support\UiLayout::class);
    // Every page's content sits in .larafire-ui, the scope of LaraFire's own layout CSS below.
    $lfContent = $__env->yieldContent('content');
@endphp

@section('content')
<div class="larafire-ui" dir="{{ larafire_dir() }}" lang="{{ larafire_locale() }}">{!! $lfContent !!}@include('firewall::partials.confirm-dialog')</div>
@overwrite

@if ($lfUi->driver() !== \Larafire\Support\UiLayout::MODE_STANDALONE)
    {{-- Inside a host layout: LaraFire brings the Bootstrap grid + utilities its pages use, scoped
         to .larafire-ui, because hosts such as Foundation 3.x ship none of them. First in the
         stack so page styles can still override it. --}}
    @prepend('styles')
        <style id="larafire-host-css">{!! larafire_host_css() !!}</style>
    @endprepend
    {{-- Bootstrap's modal / dropdown / collapse / alert behaviour when the host has no Bootstrap JS. --}}
    @push('scripts')
        <script id="larafire-host-js">{!! larafire_host_js() !!}</script>
    @endpush
@endif

@include($lfUi->bodyView())
