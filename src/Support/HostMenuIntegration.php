<?php

namespace Larafire\Support;

/**
 * Some nwidart/laravel-modules hosts offer a "Customized Menus" role layout: the sidebar shows only
 * the module menus listed in config('rolepermission.customized-menu'), grouped into sections such
 * as Services and Operation. Firewall is not in that list, so it never appeared for those roles.
 * This adds firewall::partials.menu to the chosen section, in memory, without editing the host.
 */
final class HostMenuIntegration
{
    public const MENU_VIEW = 'firewall::partials.menu';

    private const CONFIG_KEY = 'rolepermission.customized-menu';

    public static function boot(): void
    {
        try {
            $menu = config(self::CONFIG_KEY);

            if (! is_array($menu) || $menu === [] || self::listed($menu)) {
                return;
            }

            $section = strtolower(trim((string) config('firewall.ui.host_menu_section', 'operation')));

            if ($section === '' || $section === 'none' || $section === 'false') {
                return;
            }

            // Section entries render only for an enabled module of that name (Modules/Firewall,
            // created by larafire:install); top-level entries need just the view.
            if ($section === 'top_level' || ! is_array($menu[$section]['menus'] ?? null) || ! self::bridgeModuleEnabled()) {
                // No such section: show it at the top level rather than not at all.
                $menu['top_level'] = self::insertSorted((array) ($menu['top_level'] ?? []));
            } else {
                $menu[$section]['menus'] = self::insertSorted($menu[$section]['menus']);
                // Keeps the section open while a Firewall page is shown.
                $prefixes = (array) ($menu[$section]['route_prefixes'] ?? []);
                if (! in_array('admin.firewall.', $prefixes, true)) {
                    $prefixes[] = 'admin.firewall.';
                }
                $menu[$section]['route_prefixes'] = $prefixes;
            }

            config([self::CONFIG_KEY => $menu]);
        } catch (\Throwable) {
            // Never break the boot over a sidebar entry.
        }
    }

    private static function bridgeModuleEnabled(): bool
    {
        if (! class_exists(\Nwidart\Modules\Facades\Module::class)) {
            return false;
        }

        $module = \Nwidart\Modules\Facades\Module::find('Firewall');

        return $module !== null && $module->isEnabled();
    }

    /**
     * @param  array<string, mixed>  $menu
     */
    private static function listed(array $menu): bool
    {
        if (in_array(self::MENU_VIEW, (array) ($menu['top_level'] ?? []), true)) {
            return true;
        }

        foreach ($menu as $section) {
            if (is_array($section) && in_array(self::MENU_VIEW, (array) ($section['menus'] ?? []), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The host keeps each section alphabetical by view name; put Firewall in its place.
     *
     * @param  array<int, mixed>  $views
     * @return list<mixed>
     */
    private static function insertSorted(array $views): array
    {
        $views = array_values($views);

        foreach ($views as $i => $view) {
            if (is_string($view) && strcasecmp($view, self::MENU_VIEW) > 0) {
                array_splice($views, $i, 0, [self::MENU_VIEW]);

                return $views;
            }
        }

        $views[] = self::MENU_VIEW;

        return $views;
    }
}
