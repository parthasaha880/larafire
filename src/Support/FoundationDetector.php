<?php

namespace Larafire\Support;

final class FoundationDetector
{
    public function present(): bool
    {
        if (class_exists(\Mrj\Foundation\Foundation::class)) {
            return true;
        }

        if (class_exists(\Mrj\Foundation\Support\ModuleServiceProvider::class)) {
            return true;
        }

        $composer = base_path('composer.json');

        if (! is_file($composer)) {
            return false;
        }

        $json = json_decode((string) file_get_contents($composer), true);

        if (! is_array($json)) {
            return false;
        }

        $require = array_merge(
            (array) ($json['require'] ?? []),
            (array) ($json['require-dev'] ?? []),
        );

        return isset($require['mrjthedifferent/laravel-foundation']);
    }

    /**
     * nwidart/laravel-modules without Foundation: the host sidebar usually includes
     * `{module}::partials.menu` for each enabled module.
     */
    public function modulesPackagePresent(): bool
    {
        if (class_exists(\Nwidart\Modules\LaravelModulesServiceProvider::class)) {
            return true;
        }

        $json = json_decode((string) @file_get_contents(base_path('composer.json')), true);

        return is_array($json) && (isset($json['require']['nwidart/laravel-modules']) || isset($json['require-dev']['nwidart/laravel-modules']));
    }

    public function modulesPath(): string
    {
        return base_path('Modules');
    }

    public function firewallModulePath(): string
    {
        return $this->modulesPath().DIRECTORY_SEPARATOR.'Firewall';
    }

    public function sidebarConfigPath(): string
    {
        return config_path('sidebar.php');
    }

    public function modulesStatusesPath(): string
    {
        return base_path('modules_statuses.json');
    }
}
