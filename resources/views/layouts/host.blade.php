{{--
    Host chrome: the app's own <x-app-layout> (FIREWALL_UI_LAYOUT=host), so LaraFire pages use the
    host's CSS, sidebar and navbar. Pages still @extends('firewall::layouts.master') and fill the
    "breadcrumb" and "content" sections; "styles" / "scripts" pushes go to the host's stacks.
--}}
@php
    $lfUi = app(\Larafire\Support\UiLayout::class);
    $lfSlot = $lfUi->hostSlot();
@endphp
<x-dynamic-component :component="$lfUi->hostComponent()">
    @if ($lfSlot === 'header')
        <x-slot name="header">
            <div class="breadcrumb mb-0">
                <a href="{{ route($lfUi->moduleRoute()) }}" class="breadcrumb-item">{{ $lfUi->moduleLabel() }}</a>
                @yield('breadcrumb')
            </div>
        </x-slot>
    @elseif ($lfSlot === 'breadcrumb')
        <x-slot name="breadcrumb">
            <a href="{{ route($lfUi->moduleRoute()) }}" class="breadcrumb-item">{{ $lfUi->moduleLabel() }}</a>
            @yield('breadcrumb')
        </x-slot>
    @elseif ($lfSlot !== null)
        <x-slot name="breadcrumbs">
            <a href="{{ route($lfUi->moduleRoute()) }}" class="breadcrumb-item">{{ $lfUi->moduleLabel() }}</a>
            @yield('breadcrumb')
        </x-slot>
    @endif

    <div class="larafire-host">
        @if (session('success'))
            <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger border-0 shadow-sm">{{ session('error') }}</div>
        @endif

        @yield('content')
    </div>
</x-dynamic-component>
