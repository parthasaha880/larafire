<?php

namespace Larafire\Support;

use Composer\InstalledVersions;

/**
 * Installed LaraFire version.
 *
 * Composer's installed metadata is preferred (it reflects the tag actually installed);
 * VERSION is the fallback for path/dev installs — bump it with every release tag.
 */
final class LarafireVersion
{
    public const VERSION = '1.0.9';

    public const PACKAGE = 'parthasaha880/larafire';

    public static function current(): string
    {
        $installed = self::installedPretty();

        return ($installed !== null && self::isStable($installed)) ? self::normalize($installed) : self::VERSION;
    }

    /**
     * Pretty version from a fresh read of vendor/composer/installed.json.
     *
     * Composer\InstalledVersions caches its data per PHP process, so right after a
     * `composer require` in the same request it still reports the old version.
     */
    public static function installedOnDisk(): ?string
    {
        $path = function_exists('base_path') ? base_path('vendor/composer/installed.json') : null;

        if ($path === null || ! is_file($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);
        $packages = is_array($data) ? ($data['packages'] ?? $data) : [];

        foreach ((array) $packages as $package) {
            if (($package['name'] ?? null) === self::PACKAGE) {
                return self::normalize((string) ($package['version'] ?? ''));
            }
        }

        return null;
    }

    public static function installPath(): ?string
    {
        if (! class_exists(InstalledVersions::class) || ! InstalledVersions::isInstalled(self::PACKAGE)) {
            return null;
        }

        $path = InstalledVersions::getInstallPath(self::PACKAGE);

        return $path ? (realpath($path) ?: $path) : null;
    }

    /**
     * Installed from a local path repository or a dev branch (git checkout, symlink…).
     * Those installs must be updated with git, never by the in-app updater.
     */
    public static function isDevelopmentInstall(): bool
    {
        $pretty = self::installedPretty();

        if ($pretty === null) {
            return true; // not installed through Composer at all (e.g. this package repo)
        }

        if (! self::isStable($pretty)) {
            return true;
        }

        $path = self::installPath();

        return $path !== null && function_exists('base_path')
            && ! str_starts_with(str_replace('\\', '/', $path), str_replace('\\', '/', base_path('vendor')));
    }

    public static function normalize(string $version): string
    {
        return ltrim(trim($version), 'vV');
    }

    public static function isStable(string $version): bool
    {
        return (bool) preg_match('/^v?\d+\.\d+\.\d+$/i', trim($version));
    }

    private static function installedPretty(): ?string
    {
        if (! class_exists(InstalledVersions::class) || ! InstalledVersions::isInstalled(self::PACKAGE)) {
            return null;
        }

        return InstalledVersions::getPrettyVersion(self::PACKAGE);
    }
}
