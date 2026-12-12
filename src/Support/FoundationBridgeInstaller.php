<?php

namespace Larafire\Support;

use Illuminate\Support\Facades\File;

final class FoundationBridgeInstaller
{
    public function __construct(private readonly FoundationDetector $detector) {}

    /**
     * @return array{module: bool, statuses: bool, sidebar: bool|string, path: string, legacy?: bool}
     */
    public function install(bool $force = false): array
    {
        $modulePath = $this->detector->firewallModulePath();
        $stubPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'stubs'.DIRECTORY_SEPARATOR.'foundation';

        // Never write into (or re-enable) a full Modules/Firewall module that isn't our bridge:
        // it would register the same routes as the package. InstallCommand replaces it first.
        if (is_dir($modulePath) && ! LegacyFirewallModule::isBridge($modulePath)) {
            return [
                'module' => false,
                'statuses' => false,
                'sidebar' => false,
                'path' => $modulePath,
                'legacy' => true,
            ];
        }

        $createdModule = false;

        if (! is_dir($modulePath) || $force) {
            $this->copyStub($stubPath, $modulePath, $force);
            $createdModule = true;
        } else {
            // Refresh menu + permissions from package so they stay in sync.
            $this->copyFile($stubPath.'/config/menu.php', $modulePath.'/config/menu.php', true);
            $this->copyFile($stubPath.'/config/permissions.php', $modulePath.'/config/permissions.php', true);
            // Empty Blade partial so Foundation's @include(firewall::partials.menu)
            // never renders Larafire's standalone lf-nav as a second group.
            $this->copyFile(
                $stubPath.'/resources/views/partials/menu.blade.php',
                $modulePath.'/resources/views/partials/menu.blade.php',
                true,
            );
        }

        $statuses = $this->enableModule();
        $sidebar = $this->ensureSidebarGroup();

        return [
            'module' => $createdModule,
            'statuses' => $statuses,
            'sidebar' => $sidebar,
            'path' => $modulePath,
        ];
    }

    /**
     * Plain nwidart host (no Foundation): an enabled, code-free Modules/Firewall so the host
     * sidebar includes firewall::partials.menu and permission seeders find config/permissions.php.
     *
     * @return array{module: bool, statuses: bool, path: string, legacy?: bool}
     */
    public function installModulesBridge(): array
    {
        $modulePath = $this->detector->firewallModulePath();
        $packagePath = dirname(__DIR__, 2);

        if (is_dir($modulePath) && ! LegacyFirewallModule::isBridge($modulePath)) {
            return ['module' => false, 'statuses' => false, 'path' => $modulePath, 'legacy' => true];
        }

        $created = ! is_dir($modulePath);

        // A Foundation bridge left from an earlier install has a provider class that needs Foundation.
        if (! $created && is_file($modulePath.'/app/Providers/FirewallServiceProvider.php') && ! $this->detector->present()) {
            File::deleteDirectory($modulePath);
            $created = true;
        }

        $this->copyFile($packagePath.'/stubs/modules/module.json', $modulePath.'/module.json', true);
        $this->copyFile($packagePath.'/stubs/modules/README.md', $modulePath.'/README.md', true);
        $this->copyFile($packagePath.'/config/permissions.php', $modulePath.'/config/permissions.php', true);

        return [
            'module' => $created,
            'statuses' => $this->enableModule(),
            'path' => $modulePath,
        ];
    }

    private function copyStub(string $from, string $to, bool $force): void
    {
        if (! is_dir($from)) {
            throw new \RuntimeException('Foundation stubs missing at '.$from);
        }

        File::ensureDirectoryExists($to);

        foreach (File::allFiles($from) as $file) {
            $relative = $file->getRelativePathname();
            $target = $to.DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);

            File::ensureDirectoryExists(dirname($target));

            if (! $force && is_file($target) && ! str_ends_with($relative, 'menu.php') && ! str_ends_with($relative, 'permissions.php')) {
                continue;
            }

            File::copy($file->getPathname(), $target);
        }
    }

    private function copyFile(string $from, string $to, bool $force): void
    {
        if (! is_file($from)) {
            return;
        }

        File::ensureDirectoryExists(dirname($to));

        if ($force || ! is_file($to)) {
            File::copy($from, $to);
        }
    }

    private function enableModule(): bool
    {
        $path = $this->detector->modulesStatusesPath();
        $statuses = [];

        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            $statuses = is_array($decoded) ? $decoded : [];
        }

        if (($statuses['Firewall'] ?? false) === true) {
            return false;
        }

        $statuses['Firewall'] = true;

        file_put_contents(
            $path,
            json_encode($statuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL
        );

        return true;
    }

    /**
     * @return bool|string true when patched, false when already present, string message when manual
     */
    private function ensureSidebarGroup(): bool|string
    {
        $path = $this->detector->sidebarConfigPath();

        if (! is_file($path)) {
            return 'missing';
        }

        $contents = (string) file_get_contents($path);

        if (preg_match("/['\"]firewall['\"]\\s*=>/", $contents) === 1) {
            return false;
        }

        $snippet = <<<'PHP'
    'firewall' => [
        'label' => 'Firewall',
        'icon' => 'ph ph-shield-warning',
    ],

PHP;

        // Insert before the closing ]; of the returned array when possible.
        if (preg_match('/\n\];\s*$/', $contents) === 1) {
            $contents = preg_replace('/\n\];\s*$/', "\n".$snippet.'];'."\n", $contents, 1) ?? $contents;
            file_put_contents($path, $contents);

            return true;
        }

        return 'manual';
    }
}
