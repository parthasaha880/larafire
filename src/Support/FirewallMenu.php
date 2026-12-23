<?php

namespace Larafire\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Larafire\Models\FirewallLog;

/**
 * The LaraFire admin pages a user may open, as plain data: for LaraFire's own sidebar, the host
 * submenu, the floating shortcut button, the Inertia "larafire" prop and any host menu (Blade,
 * Livewire, Vue, React) that lists them itself. One list, so every menu has the same pages, order
 * and groups.
 */
final class FirewallMenu
{
    /** Group keys, in menu order. */
    public const GROUPS = ['monitoring', 'security', 'admin'];

    /**
     * Translated heading of a group (literal larafire_t calls, so the translation audit sees them).
     */
    public static function groupLabel(string $group): string
    {
        return match ($group) {
            'monitoring' => larafire_t('Monitoring'),
            'security' => larafire_t('Security'),
            default => larafire_t('Administration'),
        };
    }

    /**
     * key, label, route, route prefix that marks it active, group, Phosphor icon, generic icon, permissions.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: list<string>}>
     */
    public static function pages(): array
    {
        return [
            ['dashboard', 'Dashboard', 'admin.firewall.dashboard', 'admin.firewall.dashboard', 'monitoring', 'ph-gauge', 'gauge',
                ['View Firewall Dashboard', 'View Firewall Logs']],
            ['logs', 'Attack logs', 'admin.firewall.logs.index', 'admin.firewall.logs.', 'monitoring', 'ph-warning-octagon', 'list',
                ['View Firewall Logs', 'Delete Firewall Logs']],
            ['report', 'Report', 'admin.firewall.report.show', 'admin.firewall.report.', 'monitoring', 'ph-chart-line-up', 'chart',
                ['View Firewall Dashboard', 'View Firewall Logs', 'Edit Firewall Settings']],

            ['rules', 'Rules', 'admin.firewall.rules.index', 'admin.firewall.rules.', 'security', 'ph-shield-check', 'shield-plus',
                ['View Firewall Rules', 'Create Firewall Rule', 'Edit Firewall Rule', 'Delete Firewall Rule', 'Generate Firewall Rules']],
            ['protection', 'Protection', 'admin.firewall.protection.index', 'admin.firewall.protection.', 'security', 'ph-sliders-horizontal', 'shield-plus',
                ['Edit Firewall Settings']],
            ['ips', 'IP lists', 'admin.firewall.ips.index', 'admin.firewall.ips.', 'security', 'ph-globe-hemisphere-west', 'globe',
                ['View Firewall IPs', 'Create Firewall IP', 'Edit Firewall IP', 'Delete Firewall IP']],
            ['ip-history', 'IP history', 'admin.firewall.ip-history.index', 'admin.firewall.ip-history.', 'security', 'ph-clock-counter-clockwise', 'history',
                ['View Firewall IPs']],

            ['settings', 'Settings', 'admin.firewall.settings.index', 'admin.firewall.settings.', 'admin', 'ph-gear-six', 'gear',
                ['Edit Firewall Settings']],
            ['audit', 'Audit log', 'admin.firewall.audit.index', 'admin.firewall.audit.', 'admin', 'ph-scroll', 'history',
                ['View Firewall Audit Log', 'Edit Firewall Settings']],
        ];
    }

    /**
     * @return list<array{key: string, label: string, url: string, route: string, icon: string, ph: string, match: string, group: string, group_label: string}>
     */
    public static function items(?Authenticatable $user = null): array
    {
        $user ??= auth()->user();

        // CLI mode only: no admin pages, so no menu.
        if ($user === null || ! LarafireModes::gui()) {
            return [];
        }

        $items = [];

        foreach (self::pages() as [$key, $label, $route, $match, $group, $ph, $icon, $permissions]) {
            if (Route::has($route) && FirewallAccess::checkAny($user, $permissions)) {
                $items[] = self::item($key, $label, $route, $match, $group, $ph, $icon);
            }
        }

        // The manual is shown to anyone who sees at least one page.
        if ($items !== [] && Route::has('admin.firewall.manual')) {
            $items[] = self::item('manual', 'Manual', 'admin.firewall.manual', 'admin.firewall.manual', 'admin', 'ph-book-open', 'book');
        }

        return $items;
    }

    /**
     * The items under their group headings, empty groups left out.
     *
     * @return list<array{key: string, label: string, items: list<array<string, string>>}>
     */
    public static function grouped(?Authenticatable $user = null): array
    {
        $groups = [];

        foreach (self::items($user) as $item) {
            $groups[$item['group']] ??= ['key' => $item['group'], 'label' => $item['group_label'], 'items' => []];
            $groups[$item['group']]['items'][] = $item;
        }

        return array_values($groups);
    }

    /**
     * Attacks logged in the last 24 hours, for the badge on "Attack logs" (cached for a minute,
     * per tenant). Null when it can't be counted.
     */
    public static function recentAttacks(): ?int
    {
        try {
            return (int) Cache::remember('firewall.menu.attacks24h'.Tenancy::cacheSuffix(), 60,
                static fn (): int => FirewallLog::query()->where('created_at', '>=', now()->subDay())->count());
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Inertia prop: null for users without access, so a host menu can simply check it.
     *
     * @return array{label: string, url: string, items: list<array<string, string>>}|null
     */
    public static function forInertia(): ?array
    {
        try {
            $items = self::items();
        } catch (\Throwable) {
            return null;
        }

        if ($items === []) {
            return null;
        }

        return ['label' => larafire_t('Firewall'), 'url' => $items[0]['url'], 'items' => $items];
    }

    /**
     * @return array{key: string, label: string, url: string, route: string, icon: string, ph: string, match: string, group: string, group_label: string}
     */
    private static function item(string $key, string $label, string $route, string $match, string $group, string $ph, string $icon): array
    {
        return [
            'key' => $key,
            'label' => larafire_t($label),
            'url' => route($route),
            'route' => $route,
            'icon' => $icon,
            'ph' => $ph,
            'match' => $match,
            'group' => $group,
            'group_label' => self::groupLabel($group),
        ];
    }
}
