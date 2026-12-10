<?php

namespace Larafire\Support;

use Larafire\Enums\FrontendStack;

final class FrontendDetector
{
    public function resolve(?FrontendStack $preferred = null): FrontendStack
    {
        $preferred ??= FrontendStack::tryFrom((string) config('firewall.frontend.stack', 'auto'))
            ?? FrontendStack::Auto;

        if ($preferred !== FrontendStack::Auto) {
            return $preferred;
        }

        $packages = $this->packageJsonDependencies();

        if ($this->hasAny($packages, ['@inertiajs/react', 'react', 'react-dom', 'next'])) {
            return FrontendStack::React;
        }

        if ($this->hasAny($packages, ['@inertiajs/vue3', '@inertiajs/vue2', 'vue', 'nuxt'])) {
            return FrontendStack::Vue;
        }

        if (is_file(base_path('composer.json'))) {
            $composer = json_decode((string) file_get_contents(base_path('composer.json')), true) ?: [];
            $require = array_merge(
                (array) ($composer['require'] ?? []),
                (array) ($composer['require-dev'] ?? []),
            );

            if (isset($require['inertiajs/inertia-laravel'])) {
                // Inertia without a clear JS framework → treat as SPA-ish Vue default.
                return FrontendStack::Vue;
            }
        }

        if ($this->hasAny($packages, ['axios']) && ! is_dir(resource_path('views'))) {
            return FrontendStack::Api;
        }

        return FrontendStack::Blade;
    }

    /**
     * @return array<string, string>
     */
    private function packageJsonDependencies(): array
    {
        $path = base_path('package.json');

        if (! is_file($path)) {
            return [];
        }

        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json)) {
            return [];
        }

        return array_merge(
            (array) ($json['dependencies'] ?? []),
            (array) ($json['devDependencies'] ?? []),
        );
    }

    /**
     * @param  array<string, string>  $packages
     * @param  list<string>  $names
     */
    private function hasAny(array $packages, array $names): bool
    {
        foreach ($names as $name) {
            if (isset($packages[$name])) {
                return true;
            }
        }

        return false;
    }
}
