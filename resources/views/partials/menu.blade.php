@php
    /**
     * One menu per install:
     * - Foundation + Modules/Firewall  → sidebar from config/menu.php only (this renders nothing)
     * - LaraFire's own standalone shell → lf-nav
     * - Any other host sidebar that includes `firewall::partials.menu` (e.g. nwidart hosts that
     *   loop over enabled modules) → a host-style "nav-item-submenu" group
     */
    $foundationMenuOwnsNav = app(\Larafire\Support\FoundationDetector::class)->present()
        && is_file(base_path('Modules/Firewall/config/menu.php'));
    $lfNavMode = match (true) {
        (bool) ($lfStandaloneNav ?? false) => 'standalone',
        $foundationMenuOwnsNav => 'none',
        ! app(\Larafire\Support\UiLayout::class)->usesHostChrome() && request()->routeIs('admin.firewall.*') => 'standalone',
        default => 'host',
    };
@endphp

@if ($lfNavMode === 'none')
    {{-- Intentionally empty: Foundation sidebar already lists Firewall from Modules/Firewall/config/menu.php --}}
@elseif ($lfNavMode === 'host')
    @include('firewall::partials.menu-host')
@else
@php
    $current_route = $current_route ?? (request()->route()?->getName() ?? '');
    $canFirewallMenu = larafire_can_any([
        'View Firewall Dashboard',
        'View Firewall IPs',
        'Create Firewall IP',
        'Edit Firewall IP',
        'Delete Firewall IP',
        'View Firewall Logs',
        'Delete Firewall Logs',
        'View Firewall Rules',
        'Create Firewall Rule',
        'Edit Firewall Rule',
        'Delete Firewall Rule',
        'Generate Firewall Rules',
        'Edit Firewall Settings',
    ]);
@endphp

@if ($canFirewallMenu)
<ul class="lf-nav">
    <li class="nav-section">{{ larafire_t('Firewall') }}</li>

    @if (larafire_can('View Firewall Dashboard') || larafire_can('View Firewall Logs'))
    <li>
        <a href="{{ route('admin.firewall.dashboard') }}"
           class="{{ $current_route === 'admin.firewall.dashboard' ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-gauge') }}"></i>
            <span>{{ larafire_t('Dashboard') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can_any(['View Firewall Rules', 'Create Firewall Rule', 'Edit Firewall Rule', 'Delete Firewall Rule', 'Generate Firewall Rules']))
    <li>
        <a href="{{ route('admin.firewall.rules.index') }}"
           class="{{ str_starts_with($current_route, 'admin.firewall.rules.') ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-shield-plus') }}"></i>
            <span>{{ larafire_t('Rules') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can_any(['View Firewall IPs', 'Create Firewall IP', 'Edit Firewall IP', 'Delete Firewall IP']))
    <li>
        <a href="{{ route('admin.firewall.ips.index') }}"
           class="{{ str_starts_with($current_route, 'admin.firewall.ips.') ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-globe-hemisphere-west') }}"></i>
            <span>{{ larafire_t('IP lists') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can('View Firewall IPs'))
    <li>
        <a href="{{ route('admin.firewall.ip-history.index') }}"
           class="{{ str_starts_with($current_route, 'admin.firewall.ip-history.') ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-clock-counter-clockwise') }}"></i>
            <span>{{ larafire_t('IP history') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can_any(['View Firewall Logs', 'Delete Firewall Logs']))
    <li>
        <a href="{{ route('admin.firewall.logs.index') }}"
           class="{{ str_starts_with($current_route, 'admin.firewall.logs.') ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-list-bullets') }}"></i>
            <span>{{ larafire_t('Attack logs') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can_any(['View Firewall Dashboard', 'View Firewall Logs', 'Edit Firewall Settings']))
    <li>
        <a href="{{ route('admin.firewall.report.show') }}"
           class="{{ $current_route === 'admin.firewall.report.show' ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-chart-bar') }}"></i>
            <span>{{ larafire_t('Report') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can('Edit Firewall Settings'))
    <li>
        <a href="{{ route('admin.firewall.protection.index') }}"
           class="{{ $current_route === 'admin.firewall.protection.index' ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-shield-star') }}"></i>
            <span>{{ larafire_t('Protection') }}</span>
        </a>
    </li>
    <li>
        <a href="{{ route('admin.firewall.settings.index') }}"
           class="{{ $current_route === 'admin.firewall.settings.index' ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-gear') }}"></i>
            <span>{{ larafire_t('Settings') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can_any(['View Firewall Audit Log', 'Edit Firewall Settings']) && \Illuminate\Support\Facades\Route::has('admin.firewall.audit.index'))
    <li>
        <a href="{{ route('admin.firewall.audit.index') }}"
           class="{{ str_starts_with($current_route, 'admin.firewall.audit.') ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-scroll') }}"></i>
            <span>{{ larafire_t('Audit log') }}</span>
        </a>
    </li>
    @endif

    <li>
        <a href="{{ route('admin.firewall.manual') }}"
           class="{{ $current_route === 'admin.firewall.manual' ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-book-open') }}"></i>
            <span>{{ larafire_t('Manual') }}</span>
        </a>
    </li>
</ul>
@endif
@endif
