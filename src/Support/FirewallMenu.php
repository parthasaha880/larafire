<?php

namespace Larafire\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;

/**
 * The LaraFire admin pages a user may open, as plain data: for the floating shortcut button, the
 * Inertia "larafire" prop and any host menu (Blade, Livewire, Vue, React) that lists them itself.
 * Same pages and permissions as resources/views/partials/menu.blade.php.
 */
final class FirewallMenu
{
    /**
     * @return list<array{key: string, label: string, url: string, route: string, icon: string}>
     */
    public static function items(?Authenticatable $user = null): array
    {
        $user ??= auth()->user();

        if ($user === null) {
            return [];
        }

        $can = static fn (array $permissions): bool => FirewallAccess::checkAny($user, $permissions);

        $pages = [
            ['dashboard', 'Dashboard', 'admin.firewall.dashboard', 'gauge', ['View Firewall Dashboard', 'View Firewall Logs']],
            ['rules', 'Rules', 'admin.firewall.rules.index', 'shield-plus', ['View Firewall Rules', 'Create Firewall Rule', 'Edit Firewall Rule', 'Delete Firewall Rule', 'Generate Firewall Rules']],
            ['ips', 'IP lists', 'admin.firewall.ips.index', 'globe', ['View Firewall IPs', 'Create Firewall IP', 'Edit Firewall IP', 'Delete Firewall IP']],
            ['ip-history', 'IP history', 'admin.firewall.ip-history.index', 'history', ['View Firewall IPs']],
            ['logs', 'Attack logs', 'admin.firewall.logs.index', 'list', ['View Firewall Logs', 'Delete Firewall Logs']],
            ['report', 'Report', 'admin.firewall.report.show', 'chart', ['View Firewall Dashboard', 'View Firewall Logs', 'Edit Firewall Settings']],
            ['protection', 'Protection', 'admin.firewall.protection.index', 'shield-plus', ['Edit Firewall Settings']],
            ['settings', 'Settings', 'admin.firewall.settings.index', 'gear', ['Edit Firewall Settings']],
            ['audit', 'Audit log', 'admin.firewall.audit.index', 'history', ['View Firewall Audit Log', 'Edit Firewall Settings']],
        ];

        $items = [];

        foreach ($pages as [$key, $label, $route, $icon, $permissions]) {
            if (Route::has($route) && $can($permissions)) {
                $items[] = ['key' => $key, 'label' => larafire_t($label), 'url' => route($route), 'route' => $route, 'icon' => $icon];
            }
        }

        // The manual is shown to anyone who sees at least one page.
        if ($items !== [] && Route::has('admin.firewall.manual')) {
            $items[] = ['key' => 'manual', 'label' => larafire_t('Manual'), 'url' => route('admin.firewall.manual'), 'route' => 'admin.firewall.manual', 'icon' => 'book'];
        }

        return $items;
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
}
