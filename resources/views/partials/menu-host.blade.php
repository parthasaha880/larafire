{{--
    Firewall group for a host sidebar (Bootstrap / Limitless "nav-item-submenu" markup), used when
    the host includes `firewall::partials.menu` for every enabled module (nwidart hosts).
--}}
@php
    $current_route = $current_route ?? (request()->route()?->getName() ?? '');
    $lfOpen = str_starts_with((string) $current_route, 'admin.firewall.');
    // Same pages, order and groups as LaraFire's own sidebar (Larafire\Support\FirewallMenu).
    $lfItems = \Larafire\Support\FirewallMenu::items();
    $lfAttacks = collect($lfItems)->contains('key', 'logs') ? \Larafire\Support\FirewallMenu::recentAttacks() : null;
@endphp

@if ($lfItems !== [])
<li class="nav-item nav-item-submenu @if ($lfOpen) nav-item-expanded nav-item-open @endif">
    <a href="#" class="nav-link @if ($lfOpen) active @endif">
        <i class="ph-shield-checkered"></i>
        <span>{{ larafire_t('Firewall') }}</span>
    </a>
    <ul class="nav-group-sub collapse @if ($lfOpen) show @endif" data-submenu-title="{{ larafire_t('Firewall') }}">
        @foreach ($lfItems as $item)
            @if (! $loop->first && $item['group'] !== $lfItems[$loop->index - 1]['group'])
                <li class="nav-item-divider" role="separator"></li>
            @endif
            <li class="nav-item">
                <a href="{{ $item['url'] }}"
                   class="nav-link @if (str_starts_with((string) $current_route, $item['match'])) active @endif">
                    <i class="{{ larafire_icon($item['ph']) }} me-1"></i>
                    <span>{{ $item['label'] }}</span>
                    @if ($item['key'] === 'logs' && $lfAttacks)
                        <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill ms-auto" title="{{ larafire_t(':count attacks in the last 24 hours', ['count' => number_format($lfAttacks)]) }}">{{ $lfAttacks > 99 ? '99+' : $lfAttacks }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
</li>
@endif
