<?php

namespace Larafire\Enums;

enum FrontendStack: string
{
    case Auto = 'auto';
    case Blade = 'blade';
    case Vue = 'vue';
    case React = 'react';
    case Api = 'api';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'Auto detect (default)',
            self::Blade => 'Blade',
            self::Vue => 'Vue (Inertia / SPA)',
            self::React => 'React (Inertia / SPA)',
            self::Api => 'API only',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Auto => 'Detect Blade, Vue, React, or API from the host app.',
            self::Blade => 'Classic Laravel Blade apps (and Livewire).',
            self::Vue => 'Vue via Inertia, Vite SPA, or Nuxt-style frontends.',
            self::React => 'React via Inertia, Vite SPA, or Next-style frontends.',
            self::Api => 'JSON API / mobile clients (Sanctum, Passport, etc.).',
        };
    }

    public function isSpa(): bool
    {
        return in_array($this, [self::Vue, self::React, self::Api], true);
    }
}
