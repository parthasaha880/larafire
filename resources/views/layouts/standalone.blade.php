@php
    $lfTheme = \Larafire\Support\HostTheme::active();
    $lfAppearance = $lfTheme ? \Larafire\Support\HostTheme::appearance() : 'light';
@endphp
<!DOCTYPE html>
<html lang="{{ larafire_locale() }}" dir="{{ larafire_dir() }}"
    @if ($lfTheme) class="lf-themed{{ $lfAppearance === 'dark' ? ' dark' : '' }}" @if ($lfAppearance === 'dark') data-bs-theme="dark" data-color-theme="dark" @endif @endif>
<head>
    @if ($lfTheme && $lfAppearance === 'system')
        {{-- Same as the app: follow the system setting until the user picks light or dark. --}}
        <script>
            if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
                var lfRoot = document.documentElement;
                lfRoot.classList.add('dark');
                lfRoot.setAttribute('data-bs-theme', 'dark');
                lfRoot.setAttribute('data-color-theme', 'dark');
            }
        </script>
    @endif
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title')@else{{ larafire_t('Firewall') }}@endif — {{ config('app.name', 'Larafire') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|jetbrains-mono:400,500" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap{{ larafire_rtl() ? '.rtl' : '' }}.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <style>
        :root {
            --lf-ink: #0f172a;
            --lf-muted: #64748b;
            --lf-panel: #ffffff;
            --lf-line: #e2e8f0;
            --lf-accent: #0369a1;
            --lf-accent-soft: #e0f2fe;
            --lf-sidebar: #0b1220;
            --lf-sidebar-text: #cbd5e1;
            --lf-sidebar-active: #38bdf8;
            --lf-bg: #f1f5f9;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Instrument Sans', system-ui, sans-serif;
            color: var(--lf-ink);
            background:
                radial-gradient(1200px 500px at 10% -10%, #dbeafe 0%, transparent 55%),
                radial-gradient(900px 400px at 100% 0%, #e2e8f0 0%, transparent 50%),
                var(--lf-bg);
            min-height: 100vh;
        }
        .lf-shell { display: flex; min-height: 100vh; }
        .lf-sidebar {
            width: 260px;
            flex-shrink: 0;
            background: linear-gradient(180deg, #0b1220 0%, #111827 100%);
            color: var(--lf-sidebar-text);
            padding: 1.25rem 0.85rem;
            border-right: 1px solid rgba(148,163,184,.15);
        }
        .lf-brand {
            display: flex; align-items: center; gap: .75rem;
            padding: .35rem .65rem 1.25rem;
            border-bottom: 1px solid rgba(148,163,184,.12);
            margin-bottom: 1rem;
            text-decoration: none;
            color: #f8fafc;
        }
        .lf-brand-mark {
            width: 2.25rem; height: 2.25rem; border-radius: .7rem;
            display: grid; place-items: center;
            background: linear-gradient(135deg, #0284c7, #0ea5e9);
            color: #fff; font-size: 1.15rem;
            box-shadow: 0 8px 20px rgba(14,165,233,.35);
        }
        .lf-brand-title { font-weight: 700; letter-spacing: .02em; line-height: 1.1; }
        .lf-brand-sub { font-size: .72rem; color: #94a3b8; font-weight: 500; }
        .lf-nav { list-style: none; margin: 0; padding: 0; }
        .lf-nav .nav-section {
            font-size: .68rem; text-transform: uppercase; letter-spacing: .08em;
            color: #64748b; padding: .5rem .75rem; font-weight: 600;
        }
        .lf-nav a {
            display: flex; align-items: center; gap: .65rem;
            padding: .65rem .75rem; margin-bottom: .2rem;
            border-radius: .65rem; color: var(--lf-sidebar-text);
            text-decoration: none; font-weight: 500; font-size: .92rem;
            transition: background .15s ease, color .15s ease;
        }
        .lf-nav a:hover { background: rgba(148,163,184,.1); color: #f8fafc; }
        .lf-nav a.active {
            background: rgba(56,189,248,.12);
            color: var(--lf-sidebar-active);
            box-shadow: inset 0 0 0 1px rgba(56,189,248,.25);
        }
        .lf-nav a i { font-size: 1.15rem; opacity: .9; flex-shrink: 0; }
        .lf-nav .nav-section:not(:first-child) { margin-top: .85rem; }
        .lf-nav .lf-nav-label { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .lf-nav .lf-nav-badge {
            margin-inline-start: auto; min-width: 1.4rem; padding: .05rem .4rem; border-radius: 999px;
            background: rgba(239,68,68,.16); color: #fca5a5; font-size: .7rem; font-weight: 600;
            line-height: 1.35; text-align: center; font-variant-numeric: tabular-nums;
        }
        .lf-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .lf-topbar {
            display: flex; align-items: center; justify-content: space-between; gap: 1rem;
            padding: 1rem 1.5rem .25rem;
        }
        .lf-breadcrumbs {
            display: flex; flex-wrap: wrap; align-items: center; gap: .35rem;
            color: var(--lf-muted); font-size: .9rem;
        }
        .lf-breadcrumbs a { color: var(--lf-accent); text-decoration: none; }
        .lf-breadcrumbs .breadcrumb-item + .breadcrumb-item::before {
            content: "/"; color: #94a3b8; margin-right: .35rem;
        }
        .lf-content { padding: 0 1.5rem 2rem; }
        .font-monospace { font-family: 'JetBrains Mono', ui-monospace, monospace; }
        /* Limitless-style font-size utilities the pages use (host themes ship their own) */
        .fs-lg { font-size: 1rem !important; }
        .fs-sm { font-size: .75rem !important; }
        .fs-xs { font-size: .625rem !important; }
        @media (max-width: 991.98px) {
            .lf-shell { flex-direction: column; }
            .lf-sidebar { width: 100%; }
            .lf-nav { display: flex; flex-wrap: wrap; gap: .25rem; }
            .lf-nav .nav-section { width: 100%; }
            .lf-nav .nav-section:not(:first-child) { margin-top: .25rem; }
            .lf-nav a { margin-bottom: 0; }
        }
    </style>
    @if ($lfTheme)
        @include('firewall::layouts._host-theme')
    @endif
    @stack('styles')
</head>
<body>
@php
    $current = request()->route()?->getName() ?? '';
@endphp
<div class="lf-shell">
    <aside class="lf-sidebar">
        <a href="{{ route('admin.firewall.dashboard') }}" class="lf-brand">
            <span class="lf-brand-mark"><i class="{{ larafire_icon('ph-shield-checkered') }}" aria-hidden="true"></i></span>
            <span>
                <span class="lf-brand-title d-block">{{ larafire_t('Firewall') }}</span>
                <span class="lf-brand-sub">{{ larafire_t('Larafire WAF') }}</span>
            </span>
        </a>
        {{-- Standalone shell only: under Foundation this partial is empty and sidebar comes from Modules/Firewall/config/menu.php --}}
        @include('firewall::partials.menu', ['lfStandaloneNav' => true])
        @if ($lfTheme)
            @php
                $lfBackUrl = (string) config('firewall.ui.back_url', '');
                $lfBackUrl = $lfBackUrl !== '' ? url($lfBackUrl)
                    : (\Illuminate\Support\Facades\Route::has('dashboard') ? route('dashboard') : url('/'));
            @endphp
            <div class="lf-sidebar-footer">
                <a href="{{ $lfBackUrl }}" class="lf-back">
                    <i class="{{ larafire_icon(larafire_rtl() ? 'ph-arrow-right' : 'ph-arrow-left') }}" aria-hidden="true"></i>
                    <span>{{ larafire_t('Back to :app', ['app' => config('app.name', 'Laravel')]) }}</span>
                </a>
            </div>
        @endif
    </aside>
    <div class="lf-main">
        <div class="lf-topbar">
            <div class="lf-breadcrumbs">
                <a href="{{ route('admin.firewall.dashboard') }}" class="breadcrumb-item">{{ larafire_t('Firewall') }}</a>
                @yield('breadcrumb')
            </div>
            <div class="text-muted small d-none d-md-block">{{ auth()->user()->email ?? auth()->user()->name ?? '' }}</div>
        </div>
        <main class="lf-content">
            @if (session('success'))
                <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger border-0 shadow-sm">{{ session('error') }}</div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
</body>
</html>
