<?php

namespace Larafire\Support;

use Illuminate\Support\Str;

/**
 * Looks at the host app's own admin layout so the installer can render LaraFire inside it
 * (host CSS, sidebar, navbar) instead of LaraFire's standalone shell.
 *
 * LaraFire's pages are Bootstrap 5 markup, so the host layout is only used when the host
 * itself is Bootstrap-based; Tailwind/other hosts keep the standalone shell.
 */
final class HostThemeDetector
{
    /**
     * @return array{usable: bool, component: ?string, bootstrap: bool, tailwind: bool, slot: ?string, reason: string}
     */
    public function detect(): array
    {
        $component = $this->layoutComponent();
        $bootstrap = $this->usesBootstrap();
        $tailwind = $this->usesTailwind();
        $slot = $component !== null ? $this->breadcrumbSlot($component) : null;

        $reason = match (true) {
            $component === null => 'no <x-app-layout> component found',
            ! $bootstrap && $tailwind => 'host CSS is Tailwind (LaraFire pages are Bootstrap 5)',
            ! $bootstrap => 'host CSS is not Bootstrap',
            default => '<x-'.$component.'> with Bootstrap CSS',
        };

        return [
            'usable' => $component !== null && $bootstrap,
            'component' => $component,
            'bootstrap' => $bootstrap,
            'tailwind' => $tailwind,
            'slot' => $slot,
            'reason' => $reason,
        ];
    }

    /**
     * The host's page layout component (Laravel's convention: <x-app-layout>).
     */
    public function layoutComponent(): ?string
    {
        $configured = trim((string) config('firewall.ui.host_component', ''));

        foreach (array_unique(array_filter([$configured, 'app-layout'])) as $name) {
            if ($this->componentExists($name)) {
                return $name;
            }
        }

        return null;
    }

    public function componentExists(string $name): bool
    {
        $class = 'App\\View\\Components\\'.str_replace('.', '\\', Str::studly($name));

        if (class_exists($class)) {
            return true;
        }

        return is_file(resource_path('views/components/'.str_replace('.', '/', $name).'.blade.php'))
            || is_file(resource_path('views/components/'.str_replace('.', '/', $name).'/index.blade.php'));
    }

    /**
     * Named slot the host layout prints breadcrumbs / page header from.
     */
    public function breadcrumbSlot(string $component): ?string
    {
        $source = $this->layoutSource($component);

        foreach (['breadcrumbs', 'breadcrumb', 'header'] as $slot) {
            if (preg_match('/\$'.$slot.'\b/', $source) === 1) {
                return $slot;
            }
        }

        return null;
    }

    public function usesBootstrap(): bool
    {
        $json = json_decode((string) @file_get_contents(base_path('package.json')), true);
        $deps = is_array($json) ? array_merge((array) ($json['dependencies'] ?? []), (array) ($json['devDependencies'] ?? [])) : [];

        if (isset($deps['bootstrap'])) {
            return true;
        }

        // Themes that ship Bootstrap as static assets (Limitless, AdminLTE, CoreUI …).
        return preg_match('/bootstrap|data-bs-(toggle|target|dismiss)/i', $this->layoutsText()) === 1;
    }

    public function usesTailwind(): bool
    {
        $json = json_decode((string) @file_get_contents(base_path('package.json')), true);
        $deps = is_array($json) ? array_merge((array) ($json['dependencies'] ?? []), (array) ($json['devDependencies'] ?? [])) : [];

        if (isset($deps['tailwindcss']) || isset($deps['@tailwindcss/vite'])) {
            return true;
        }

        return preg_match('/@tailwind|@import\s+["\']tailwindcss/', (string) @file_get_contents(resource_path('css/app.css'))) === 1;
    }

    private function layoutSource(string $component): string
    {
        $files = [
            resource_path('views/components/'.str_replace('.', '/', $component).'.blade.php'),
            resource_path('views/layouts/app.blade.php'),
        ];

        // Class component: read the view its render() returns, e.g. view('layouts.app').
        $class = 'App\\View\\Components\\'.str_replace('.', '\\', Str::studly($component));
        if (class_exists($class)) {
            $code = (string) @file_get_contents((new \ReflectionClass($class))->getFileName() ?: '');
            if (preg_match("/view\\(\\s*['\"]([\\w.\\-\\/]+)['\"]/", $code, $match) === 1) {
                array_unshift($files, resource_path('views/'.str_replace('.', '/', $match[1]).'.blade.php'));
            }
        }

        $source = '';
        foreach (array_unique($files) as $file) {
            if (is_file($file)) {
                $source .= (string) file_get_contents($file);
                // Partials the layout includes (page header, navbar …).
                preg_match_all("/@include\\(\\s*['\"]([\\w.\\-]+)['\"]/", $source, $includes);
                foreach (array_slice(array_unique($includes[1]), 0, 25) as $view) {
                    $partial = resource_path('views/'.str_replace('.', '/', $view).'.blade.php');
                    if (is_file($partial)) {
                        $source .= (string) file_get_contents($partial);
                    }
                }
                break;
            }
        }

        return $source;
    }

    private function layoutsText(): string
    {
        $text = '';
        $dir = resource_path('views/layouts');

        if (is_dir($dir)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            $count = 0;
            foreach ($files as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php') && $count++ < 60) {
                    $text .= (string) file_get_contents($file->getPathname());
                }
            }
        }

        foreach (['views/components/app-layout.blade.php', 'css/app.css', 'js/app.js'] as $path) {
            $text .= (string) @file_get_contents(resource_path($path));
        }

        // resources/js/bootstrap.js is Laravel's axios setup file, not the CSS framework.
        return str_replace(["import './bootstrap'", 'import "./bootstrap"', "require('./bootstrap')"], '', $text);
    }
}
