@php
    /**
     * One menu per install:
     * - Foundation + Modules/Firewall → sidebar from config/menu.php only
     * - Standalone / non-Foundation → this lf-nav
     */
    $foundationMenuOwnsNav = app(\Larafire\Support\FoundationDetector::class)->present()
        && is_file(base_path('Modules/Firewall/config/menu.php'));
@endphp

@if ($foundationMenuOwnsNav)
    {{-- Intentionally empty: Foundation sidebar already lists Firewall from Modules/Firewall/config/menu.php --}}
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
    <li class="nav-section">{{ __('firewall::menu.firewall') }}</li>

    @if (larafire_can('View Firewall Dashboard') || larafire_can('View Firewall Logs'))
    <li>
        <a href="{{ route('admin.firewall.dashboard') }}"
           class="{{ $current_route === 'admin.firewall.dashboard' ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-gauge') }}"></i>
            <span>{{ __('firewall::menu.firewall_dashboard') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can_any(['View Firewall Rules', 'Create Firewall Rule', 'Edit Firewall Rule', 'Delete Firewall Rule', 'Generate Firewall Rules']))
    <li>
        <a href="{{ route('admin.firewall.rules.index') }}"
           class="{{ str_starts_with($current_route, 'admin.firewall.rules.') ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-shield-plus') }}"></i>
            <span>{{ __('firewall::menu.firewall_rules') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can_any(['View Firewall IPs', 'Create Firewall IP', 'Edit Firewall IP', 'Delete Firewall IP']))
    <li>
        <a href="{{ route('admin.firewall.ips.index') }}"
           class="{{ str_starts_with($current_route, 'admin.firewall.ips.') ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-globe-hemisphere-west') }}"></i>
            <span>{{ __('firewall::menu.firewall_ips') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can_any(['View Firewall Logs', 'Delete Firewall Logs']))
    <li>
        <a href="{{ route('admin.firewall.logs.index') }}"
           class="{{ str_starts_with($current_route, 'admin.firewall.logs.') ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-list-bullets') }}"></i>
            <span>{{ __('firewall::menu.firewall_logs') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can_any(['View Firewall Dashboard', 'View Firewall Logs', 'Edit Firewall Settings']))
    <li>
        <a href="{{ route('admin.firewall.report.show') }}"
           class="{{ $current_route === 'admin.firewall.report.show' ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-chart-bar') }}"></i>
            <span>{{ __('firewall::menu.firewall_report') }}</span>
        </a>
    </li>
    @endif

    @if (larafire_can('Edit Firewall Settings'))
    <li>
        <a href="{{ route('admin.firewall.settings.index') }}"
           class="{{ $current_route === 'admin.firewall.settings.index' ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-gear') }}"></i>
            <span>{{ __('firewall::menu.firewall_settings') }}</span>
        </a>
    </li>
    @endif

    <li>
        <a href="{{ route('admin.firewall.manual') }}"
           class="{{ $current_route === 'admin.firewall.manual' ? 'active' : '' }}">
            <i class="{{ larafire_icon('ph-book-open') }}"></i>
            <span>{{ __('firewall::menu.firewall_manual') }}</span>
        </a>
    </li>
</ul>
@endif
@endif
