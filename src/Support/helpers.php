<?php

use Larafire\Support\FirewallAccess;

if (! function_exists('larafire_number')) {
    function larafire_number(int|float|string|null $value, int $decimals = 0): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        return number_format((float) $value, $decimals);
    }
}

if (! function_exists('locale_number')) {
    function locale_number(int|float|string|null $value, int $decimals = 0): string
    {
        return larafire_number($value, $decimals);
    }
}

if (! function_exists('larafire_can')) {
    function larafire_can(?string $permission, $user = null): bool
    {
        return FirewallAccess::check($user ?? auth()->user(), (string) $permission);
    }
}

if (! function_exists('larafire_can_any')) {
    /**
     * @param  list<string>  $permissions
     */
    function larafire_can_any(array $permissions, $user = null): bool
    {
        return FirewallAccess::checkAny($user ?? auth()->user(), $permissions);
    }
}

if (! function_exists('larafire_user_model')) {
    /**
     * @return class-string
     */
    function larafire_user_model(): string
    {
        return (string) (config('firewall.user_model')
            ?? config('auth.providers.users.model')
            ?? \Illuminate\Foundation\Auth\User::class);
    }
}
