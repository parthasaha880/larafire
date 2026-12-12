<?php

namespace Larafire\Support;

use Illuminate\Support\Facades\File;
use Throwable;

/**
 * A full "Firewall" module in Modules/Firewall that is NOT LaraFire's thin Foundation bridge —
 * typically the in-app module LaraFire was extracted from. It registers the same routes
 * (admin.firewall.*), middleware aliases, views and tables, so the two must never run together.
 *
 * - At runtime the package stays dormant while such a module is active (no duplicate routes).
 * - larafire:install backs it up and replaces it with the bridge.
 * - larafire:update / uninstall never write into or delete it.
 */
final class LegacyFirewallModule
{
    /** Both bridge stubs (Foundation and plain nwidart) carry this in module.json's description. */
    public const BRIDGE_DESCRIPTION = 'bridge for parthasaha880/larafire';

    private const LEGACY_MIDDLEWARE = 'Modules\\Firewall\\Http\\Middleware\\Firewall';

    private const PACKAGE_MIDDLEWARE = 'Larafire\\Http\\Middleware\\Firewall';

    private static ?bool $active = null;

    public static function path(): string
    {
        return base_path('Modules'.DIRECTORY_SEPARATOR.'Firewall');
    }

    public static function exists(): bool
    {
        return is_dir(self::path());
    }

    /**
     * LaraFire's own bridge: created from stubs/foundation (no routes, no controllers).
     */
    public static function isBridge(?string $path = null): bool
    {
        $path ??= self::path();

        if (! is_dir($path)) {
            return false;
        }

        $manifest = json_decode((string) @file_get_contents($path.DIRECTORY_SEPARATOR.'module.json'), true);

        if (is_array($manifest) && str_contains((string) ($manifest['description'] ?? ''), self::BRIDGE_DESCRIPTION)) {
            return true;
        }

        return ! is_dir($path.DIRECTORY_SEPARATOR.'routes')
            && ! is_dir($path.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http');
    }

    /**
     * A full module (own routes/controllers) that is not LaraFire's bridge.
     */
    public static function isLegacy(): bool
    {
        return self::exists() && ! self::isBridge();
    }

    public static function isEnabled(): bool
    {
        $statuses = self::statuses();

        // No statuses file: nwidart/Foundation treat discovered modules as enabled.
        return $statuses === null ? true : (bool) ($statuses['Firewall'] ?? false);
    }

    /**
     * Legacy module present AND enabled — the package must not register its own routes.
     */
    public static function isActive(): bool
    {
        return self::$active ??= self::isLegacy() && self::isEnabled();
    }

    public static function forget(): void
    {
        self::$active = null;
    }

    /**
     * Back up the legacy module and take it out of Modules/.
     *
     * @return array{backup: string, removed: bool, disabled: bool, bootstrap_patched: bool, error: ?string}
     */
    public static function replace(): array
    {
        $backup = storage_path('app'.DIRECTORY_SEPARATOR.'larafire'.DIRECTORY_SEPARATOR.'legacy-module-'.date('Ymd-His'));
        File::ensureDirectoryExists($backup);

        foreach (['bootstrap/app.php', 'modules_statuses.json'] as $file) {
            if (is_file(base_path($file))) {
                File::ensureDirectoryExists(dirname($backup.DIRECTORY_SEPARATOR.$file));
                File::copy(base_path($file), $backup.DIRECTORY_SEPARATOR.$file);
            }
        }

        $target = $backup.DIRECTORY_SEPARATOR.'Modules-Firewall';
        $removed = false;
        $error = null;

        // Rename first: atomic, so a locked folder is never left half-deleted.
        try {
            $removed = @rename(self::path(), $target);
        } catch (Throwable) {
            $removed = false;
        }

        if (! $removed) {
            // Folder is locked (IDE, watcher, open terminal) or on another volume: copy it and disable it.
            try {
                if (! File::copyDirectory(self::path(), $target)) {
                    throw new \RuntimeException('copy failed');
                }
            } catch (Throwable $exception) {
                // Never leave a partial backup that uninstall could "restore" later.
                File::deleteDirectory($backup);

                throw new \RuntimeException('Modules/Firewall is locked by another program ('.$exception->getMessage()
                    .'). Nothing was changed: close programs using it and run php artisan larafire:install again.');
            }
            $error = 'Modules/Firewall could not be moved (in use by another program). It was disabled instead; '
                .'close programs using it and run php artisan larafire:install again to finish.';
        }

        $disabled = self::setEnabled(false);
        // Drop the old module's middleware lines instead of pointing them at the package: LaraFire
        // attaches itself to the middleware groups, so bootstrap/app.php never depends on it and
        // even a plain `composer remove` cannot leave a "Target class does not exist" error behind.
        $patch = (new BootstrapAppPatcher)->removeReferences('Modules\\Firewall\\');
        $patched = $patch['changed'];

        if ($patched && is_file(base_path('bootstrap/app.php'))) {
            file_put_contents($backup.DIRECTORY_SEPARATOR.'bootstrap-app.patched.sha1', sha1_file(base_path('bootstrap/app.php')));
        }

        file_put_contents($backup.DIRECTORY_SEPARATOR.'README.txt', implode(PHP_EOL, [
            'Backup of the previous Modules/Firewall module, taken by php artisan larafire:install on '.date('c').'.',
            'Restore with: php artisan larafire:uninstall --restore-legacy-module',
            'or copy Modules-Firewall back to Modules/Firewall, set "Firewall": true in modules_statuses.json',
            'and copy bootstrap/app.php from this folder back (it has the old module\'s middleware lines).',
            '',
        ]));

        self::forget();

        return ['backup' => $backup, 'removed' => $removed, 'disabled' => $disabled, 'bootstrap_patched' => $patched, 'error' => $error];
    }

    /**
     * Newest backup made by replace(), if any.
     */
    public static function latestBackup(): ?string
    {
        $dirs = glob(storage_path('app'.DIRECTORY_SEPARATOR.'larafire'.DIRECTORY_SEPARATOR.'legacy-module-*'), GLOB_ONLYDIR) ?: [];
        rsort($dirs);

        foreach ($dirs as $dir) {
            if (is_dir($dir.DIRECTORY_SEPARATOR.'Modules-Firewall')) {
                return $dir;
            }
        }

        return null;
    }

    /**
     * Put a backed-up legacy module back (used by larafire:uninstall).
     */
    public static function restore(string $backup): bool
    {
        $source = $backup.DIRECTORY_SEPARATOR.'Modules-Firewall';

        if (! is_dir($source) || self::exists()) {
            return false;
        }

        File::copyDirectory($source, self::path());
        self::setEnabled(true);
        self::restoreBootstrap($backup);
        self::forget();

        return true;
    }

    /**
     * Host files (outside the old module) that still use Modules\Firewall\ classes.
     *
     * @return list<string> paths relative to the project root
     */
    public static function remainingReferences(): array
    {
        $found = [];
        $roots = ['app', 'bootstrap', 'config', 'routes', 'Modules'];

        foreach ($roots as $root) {
            $dir = base_path($root);

            if (! is_dir($dir)) {
                continue;
            }

            $files = $root === 'bootstrap'
                ? array_filter([base_path('bootstrap/app.php'), base_path('bootstrap/providers.php')], 'is_file')
                : array_map(fn ($f) => $f->getPathname(), File::allFiles($dir));

            foreach ($files as $file) {
                $normalized = str_replace('\\', '/', $file);

                if (! str_ends_with($normalized, '.php') || str_contains($normalized, '/Modules/Firewall/')) {
                    continue;
                }

                if (str_contains((string) @file_get_contents($file), 'Modules\\Firewall\\')) {
                    $found[] = ltrim(str_replace(str_replace('\\', '/', base_path()), '', $normalized), '/');
                }

                if (count($found) >= 10) {
                    return $found;
                }
            }
        }

        return $found;
    }

    public static function setEnabled(bool $enabled): bool
    {
        $path = base_path('modules_statuses.json');
        $statuses = self::statuses();

        if ($statuses === null || ! array_key_exists('Firewall', $statuses) && ! $enabled) {
            return false;
        }

        $statuses['Firewall'] = $enabled;

        return file_put_contents($path, json_encode($statuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL) !== false;
    }

    /**
     * Give the restored module its middleware lines back.
     *
     * @return bool false when bootstrap/app.php was edited since install and must be fixed by hand
     */
    public static function restoreBootstrap(string $backup): bool
    {
        $current = base_path('bootstrap'.DIRECTORY_SEPARATOR.'app.php');
        $original = $backup.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
        $hashFile = $backup.DIRECTORY_SEPARATOR.'bootstrap-app.patched.sha1';

        // Unchanged since larafire:install removed the lines: put the original file back.
        if (is_file($original) && is_file($hashFile) && is_file($current)
            && trim((string) file_get_contents($hashFile)) === sha1_file($current)) {
            return File::copy($original, $current);
        }

        // Installs made by earlier versions pointed the lines at the package instead.
        if (self::swapMiddleware(self::PACKAGE_MIDDLEWARE, self::LEGACY_MIDDLEWARE)) {
            return true;
        }

        return ! is_file($original) || ! str_contains((string) file_get_contents($original), 'Modules\\Firewall\\');
    }

    /**
     * Swap the Firewall middleware class referenced in bootstrap/app.php.
     */
    private static function swapMiddleware(string $from, string $to): bool
    {
        $file = base_path('bootstrap'.DIRECTORY_SEPARATOR.'app.php');

        if (! is_file($file)) {
            return false;
        }

        $contents = (string) file_get_contents($file);

        if (! str_contains($contents, $from)) {
            return false;
        }

        return file_put_contents($file, str_replace($from, $to, $contents)) !== false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function statuses(): ?array
    {
        $path = base_path('modules_statuses.json');

        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }
}
