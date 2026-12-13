{{--
    Host chrome for mrjthedifferent/laravel-foundation (and compatible apps).
    Pages still @extends('firewall::layouts.master') and fill breadcrumb + content.

    <x-dynamic-component> resolves "module-layout" when the page renders, not when Blade compiles:
    `php artisan view:cache` compiles every LaraFire view, also on apps without this component.
--}}
<x-dynamic-component
    component="module-layout"
    :route="app(\Larafire\Support\UiLayout::class)->moduleRoute()"
    :label="app(\Larafire\Support\UiLayout::class)->moduleLabel()"
/>
