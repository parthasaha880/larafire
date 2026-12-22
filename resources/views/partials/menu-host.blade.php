{{--
    Firewall group for a host sidebar (Bootstrap / Limitless "nav-item-submenu" markup), used when
    the host includes `firewall::partials.menu` for every enabled module (nwidart hosts).
--}}
@php
    $current_route = $current_route ?? (request()->route()?->getName() ?? '');
    $lfOpen = str_starts_with((string) $current_route, 'admin.firewall.');
    $lfItems = array_values(array_filter([
        ['route' => 'admin.firewall.dashboard', 'match' => 'admin.firewall.dashboard', 'icon' => 'ph-gauge', 'label' => 'firewall_dashboard',
            'can' => ['View Firewall Dashboard', 'View Firewall Logs']],
        ['route' => 'admin.firewall.rules.index', 'match' => 'admin.firewall.rules.', 'icon' => 'ph-shield-plus', 'label' => 'firewall_rules',
            'can' => ['View Firewall Rules', 'Create Firewall Rule', 'Edit Firewall Rule', 'Delete Firewall Rule', 'Generate Firewall Rules']],
        ['route' => 'admin.firewall.ips.index', 'match' => 'admin.firewall.ips.', 'icon' => 'ph-globe-hemisphere-west', 'label' => 'firewall_ips',
            'can' => ['View Firewall IPs', 'Create Firewall IP', 'Edit Firewall IP', 'Delete Firewall IP']],
        ['route' => 'admin.firewall.ip-history.index', 'match' => 'admin.firewall.ip-history.', 'icon' => 'ph-clock-counter-clockwise', 'label' => 'firewall_ip_history',
            'can' => ['View Firewall IPs']],
        ['route' => 'admin.firewall.logs.index', 'match' => 'admin.firewall.logs.', 'icon' => 'ph-list-bullets', 'label' => 'firewall_logs',
            'can' => ['View Firewall Logs', 'Delete Firewall Logs']],
        ['route' => 'admin.firewall.report.show', 'match' => 'admin.firewall.report.', 'icon' => 'ph-chart-bar', 'label' => 'firewall_report',
            'can' => ['View Firewall Dashboard', 'View Firewall Logs', 'Edit Firewall Settings']],
        ['route' => 'admin.firewall.protection.index', 'match' => 'admin.firewall.protection.', 'icon' => 'ph-shield-star', 'label' => 'firewall_protection',
            'can' => ['Edit Firewall Settings']],
        ['route' => 'admin.firewall.settings.index', 'match' => 'admin.firewall.settings.', 'icon' => 'ph-gear', 'label' => 'firewall_settings',
            'can' => ['Edit Firewall Settings']],
        ['route' => 'admin.firewall.audit.index', 'match' => 'admin.firewall.audit.', 'icon' => 'ph-scroll', 'label' => 'firewall_audit',
            'can' => ['View Firewall Audit Log', 'Edit Firewall Settings']],
        ['route' => 'admin.firewall.manual', 'match' => 'admin.firewall.manual', 'icon' => 'ph-book-open', 'label' => 'firewall_manual',
            'can' => \Larafire\Http\Controllers\FirewallManualController::PERMISSIONS],
    ], fn (array $item) => \Illuminate\Support\Facades\Route::has($item['route']) && larafire_can_any($item['can'])));
@endphp

@if ($lfItems !== [])
<li class="nav-item nav-item-submenu @if ($lfOpen) nav-item-expanded nav-item-open @endif">
    <a href="#" class="nav-link @if ($lfOpen) active @endif">
        <i class="ph-shield-checkered"></i>
        <span>{{ larafire_t('Firewall') }}</span>
    </a>
    <ul class="nav-group-sub collapse @if ($lfOpen) show @endif" data-submenu-title="{{ larafire_t('Firewall') }}">
        @foreach ($lfItems as $item)
            <li class="nav-item">
                <a href="{{ route($item['route']) }}"
                   class="nav-link @if (str_starts_with((string) $current_route, $item['match'])) active @endif">
                    <i class="{{ $item['icon'] }} me-1"></i>
                    {{ larafire_t(\Larafire\Support\Languages::menuLabel($item['label'])) }}
                </a>
            </li>
        @endforeach
    </ul>
</li>
@endif
