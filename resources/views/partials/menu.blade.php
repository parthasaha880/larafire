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
    $lfGroups = \Larafire\Support\FirewallMenu::grouped();
    $lfAttacks = collect($lfGroups)->pluck('items')->flatten(1)->contains('key', 'logs')
        ? \Larafire\Support\FirewallMenu::recentAttacks() : null;
@endphp

@if ($lfGroups !== [])
<nav aria-label="{{ larafire_t('Firewall') }}">
<ul class="lf-nav">
    @foreach ($lfGroups as $group)
        <li class="nav-section" role="presentation">{{ $group['label'] }}</li>
        @foreach ($group['items'] as $item)
            @php($lfActive = str_starts_with($current_route, $item['match']))
            <li>
                <a href="{{ $item['url'] }}" class="{{ $lfActive ? 'active' : '' }}" @if ($lfActive) aria-current="page" @endif>
                    <i class="{{ larafire_icon($item['ph']) }}" aria-hidden="true"></i>
                    <span class="lf-nav-label">{{ $item['label'] }}</span>
                    @if ($item['key'] === 'logs' && $lfAttacks)
                        <span class="lf-nav-badge" title="{{ larafire_t(':count attacks in the last 24 hours', ['count' => number_format($lfAttacks)]) }}">{{ $lfAttacks > 99 ? '99+' : $lfAttacks }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    @endforeach
</ul>
</nav>
@endif
@endif
