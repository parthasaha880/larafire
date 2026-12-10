{{--
    Host chrome for mrjthedifferent/laravel-foundation (and compatible apps).
    Pages still @extends('firewall::layouts.master') and fill breadcrumb + content.
--}}
<x-module-layout
    :route="app(\Larafire\Support\UiLayout::class)->moduleRoute()"
    :label="app(\Larafire\Support\UiLayout::class)->moduleLabel()"
/>
