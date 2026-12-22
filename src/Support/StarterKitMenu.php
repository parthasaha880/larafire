<?php

namespace Larafire\Support;

/**
 * Adds a "Firewall" entry to the sidebar of the Laravel starter kits, which LaraFire cannot reach
 * from Blade: Inertia + Vue (AppSidebar.vue), Inertia + React (app-sidebar.tsx) and Livewire Flux
 * (sidebar.blade.php). The entry shows only for users with access (the "larafire" Inertia prop, or
 * FirewallMenu::items() in Blade) and opens the Firewall dashboard.
 *
 * The added lines sit between "larafire:menu" markers, so the change is idempotent and remove()
 * (also run by larafire:uninstall) restores the file. The original is copied to
 * storage/app/larafire/backups first. Vue and React apps must rebuild their assets afterwards.
 */
final class StarterKitMenu
{
    private const START = 'larafire:menu-start';

    private const END = 'larafire:menu-end';

    /**
     * @return array{kind: string, file: string}|null
     */
    public static function detect(): ?array
    {
        $candidates = [
            ['vue', resource_path('js/components/AppSidebar.vue')],
            ['react', resource_path('js/components/app-sidebar.tsx')],
            ['react', resource_path('js/components/AppSidebar.tsx')],
            ['flux', resource_path('views/components/layouts/app/sidebar.blade.php')],
            ['flux', resource_path('views/layouts/app/sidebar.blade.php')],
        ];

        foreach ($candidates as [$kind, $file]) {
            if (is_file($file)) {
                return ['kind' => $kind, 'file' => $file];
            }
        }

        return null;
    }

    private static ?bool $installed = null;

    public static function installed(): bool
    {
        if (self::$installed !== null) {
            return self::$installed;
        }

        $found = self::detect();

        return self::$installed = $found !== null && str_contains((string) file_get_contents($found['file']), self::START);
    }

    public static function needsBuild(string $kind): bool
    {
        return in_array($kind, ['vue', 'react'], true);
    }

    /**
     * @return 'added'|'present'|'missing'|'manual'
     */
    public static function install(): string
    {
        $found = self::detect();

        if ($found === null) {
            return 'missing';
        }

        $file = $found['file'];
        $contents = (string) file_get_contents($file);

        if (str_contains($contents, self::START)) {
            return 'present';
        }

        $patched = match ($found['kind']) {
            'vue' => self::patchVue($contents),
            'react' => self::patchReact($contents),
            default => self::patchFlux($contents),
        };

        if ($patched === null) {
            return 'manual';
        }

        self::backup($file, $contents);
        self::$installed = null;

        return file_put_contents($file, $patched) !== false ? 'added' : 'manual';
    }

    /**
     * @return 'removed'|'absent'|'missing'
     */
    public static function remove(): string
    {
        $found = self::detect();

        if ($found === null) {
            return 'missing';
        }

        $contents = (string) file_get_contents($found['file']);

        if (! str_contains($contents, self::START)) {
            return 'absent';
        }

        $eol = self::eol($contents);
        self::$installed = null;
        // Blocks are whole lines between the markers (with their comment syntax).
        $restored = (string) preg_replace('/\R?[^\r\n]*'.preg_quote(self::START, '/').'.*?'.preg_quote(self::END, '/').'[^\r\n]*/s', '', $contents);
        $restored = str_replace(
            [':items="larafireNavItems"', 'items={useLarafireNavItems(mainNavItems)}'],
            [':items="mainNavItems"', 'items={mainNavItems}'],
            $restored
        );

        if ($found['kind'] === 'react') {
            $restored = rtrim($restored).$eol;
        }

        file_put_contents($found['file'], $restored === '' ? $contents : $restored);

        return 'removed';
    }

    private static function patchVue(string $contents): ?string
    {
        if (preg_match_all('/<NavMain\s+:items="mainNavItems"/', $contents) !== 1 || ! str_contains($contents, '</script>')) {
            return null;
        }

        $eol = self::eol($contents);
        $icon = self::iconPackage('vue');
        $iconImport = $icon !== null ? "import { ShieldCheck as LarafireIcon } from '{$icon}';".$eol : '';
        $iconProp = $icon !== null ? ', icon: LarafireIcon' : '';

        $block = '// '.self::START.' (added by LaraFire; `php artisan larafire:menu --remove` takes it out)'.$eol
            ."import { usePage as larafireUsePage } from '@inertiajs/vue3';".$eol
            ."import { computed as larafireComputed } from 'vue';".$eol
            .$iconImport
            .'const larafirePage = larafireUsePage();'.$eol
            .'const larafireNavItems = larafireComputed(() => {'.$eol
            .'    const larafire = larafirePage.props.larafire as { label: string; url: string } | null | undefined;'.$eol
            .$eol
            .'    return larafire ? [...mainNavItems, { title: larafire.label, href: larafire.url'.$iconProp.' }] : mainNavItems;'.$eol
            .'});'.$eol
            .'// '.self::END.$eol;

        $at = strpos($contents, '</script>');
        $patched = substr($contents, 0, $at).$block.substr($contents, $at);

        return (string) preg_replace('/<NavMain(\s+):items="mainNavItems"/', '<NavMain$1:items="larafireNavItems"', $patched, 1);
    }

    private static function patchReact(string $contents): ?string
    {
        if (preg_match_all('/<NavMain\s+items=\{mainNavItems\}/', $contents) !== 1) {
            return null;
        }

        $eol = self::eol($contents);
        $icon = self::iconPackage('react');
        $iconImport = $icon !== null ? "import { ShieldCheck as LarafireIcon } from '{$icon}';".$eol : '';
        $iconProp = $icon !== null ? ', icon: LarafireIcon' : '';

        $block = $eol.'// '.self::START.' (added by LaraFire; `php artisan larafire:menu --remove` takes it out)'.$eol
            ."import { usePage as larafireUsePage } from '@inertiajs/react';".$eol
            .$iconImport
            .'function useLarafireNavItems<T>(items: T[]): T[] {'.$eol
            .'    const larafire = larafireUsePage<{ larafire?: { label: string; url: string } | null }>().props.larafire;'.$eol
            .$eol
            .'    return larafire ? [...items, { title: larafire.label, href: larafire.url'.$iconProp.' } as T] : items;'.$eol
            .'}'.$eol
            .'// '.self::END.$eol;

        $patched = (string) preg_replace('/<NavMain(\s+)items=\{mainNavItems\}/', '<NavMain$1items={useLarafireNavItems(mainNavItems)}', $contents, 1);

        return rtrim($patched).$eol.$block;
    }

    private static function patchFlux(string $contents): ?string
    {
        // The first navigation group of the kit ("Platform"); newer kits use flux:sidebar.*.
        if (preg_match('/<\/flux:(navlist|sidebar)\.group>/', $contents, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $tag = $match[1][0];
        $at = $match[0][1];
        $eol = self::eol($contents);
        $lineStart = strrpos(substr($contents, 0, $at), "\n");
        $indent = $lineStart === false ? '' : (string) preg_replace('/\S.*/s', '', substr($contents, $lineStart + 1, $at - $lineStart - 1));
        $inner = $indent.'    ';

        $block = $inner.'{{-- '.self::START.' (added by LaraFire; php artisan larafire:menu --remove takes it out) --}}'.$eol
            .$inner.'@if ($larafireMenu = \\Larafire\\Support\\FirewallMenu::items())'.$eol
            .$inner.'    <flux:'.$tag.'.item icon="shield-check" :href="$larafireMenu[0][\'url\']" :current="request()->routeIs(\'admin.firewall.*\')">{{ larafire_t(\'Firewall\') }}</flux:'.$tag.'.item>'.$eol
            .$inner.'@endif'.$eol
            .$inner.'{{-- '.self::END.' --}}'.$eol
            .$indent;

        $lineBegin = $lineStart === false ? 0 : $lineStart + 1;

        return substr($contents, 0, $lineBegin).$block.substr($contents, $at);
    }

    private static function iconPackage(string $framework): ?string
    {
        $package = json_decode((string) @file_get_contents(base_path('package.json')), true);
        $deps = array_merge((array) ($package['dependencies'] ?? []), (array) ($package['devDependencies'] ?? []));
        $options = $framework === 'vue' ? ['@lucide/vue', 'lucide-vue-next'] : ['@lucide/react', 'lucide-react'];

        foreach ($options as $name) {
            if (isset($deps[$name])) {
                return $name;
            }
        }

        return null;
    }

    private static function backup(string $file, string $contents): void
    {
        $dir = storage_path('app/larafire/backups');

        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        @file_put_contents($dir.'/'.basename($file).'.'.date('Ymd-His').'.bak', $contents);
    }

    /** Path relative to the app, with forward slashes, for messages. */
    public static function relative(string $file): string
    {
        $base = str_replace('\\', '/', base_path()).'/';
        $file = str_replace('\\', '/', $file);

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    private static function eol(string $contents): string
    {
        return str_contains($contents, "\r\n") ? "\r\n" : "\n";
    }
}
