<?php

namespace Larafire\Support;

use Larafire\Models\FirewallSetting;
use Throwable;

/**
 * How LaraFire is managed: GUI mode (the web admin pages) and CLI mode (the php artisan larafire:*
 * management commands). Both are on by default. The firewall protects requests in every mode;
 * the modes only decide where people manage it.
 *
 * The choice is stored in the settings table (larafire:mode, larafire:install --gui|--cli), so it
 * works with config:cache. Until it is set, FIREWALL_GUI / FIREWALL_CLI decide.
 */
final class LarafireModes
{
    public const GUI = 'gui';

    public const CLI = 'cli';

    public const ALL = [self::GUI, self::CLI];

    private const KEY = 'modes';

    public static function gui(): bool
    {
        return self::enabled(self::GUI);
    }

    public static function cli(): bool
    {
        return self::enabled(self::CLI);
    }

    public static function enabled(string $mode): bool
    {
        $stored = self::stored();

        if (array_key_exists($mode, $stored)) {
            return (bool) $stored[$mode];
        }

        return self::fromConfig($mode);
    }

    /**
     * @return array{gui: bool, cli: bool}
     */
    public static function current(): array
    {
        return [self::GUI => self::gui(), self::CLI => self::cli()];
    }

    /** "settings" when larafire:mode or the installer saved the modes, else "env". */
    public static function source(): string
    {
        return self::stored() !== [] ? 'settings' : 'env';
    }

    /** Label for the current combination: "GUI + CLI", "GUI only" or "CLI only". */
    public static function label(?array $modes = null): string
    {
        $modes ??= self::current();

        return match (true) {
            $modes[self::GUI] && $modes[self::CLI] => 'GUI + CLI',
            $modes[self::GUI] => 'GUI only',
            default => 'CLI only',
        };
    }

    /**
     * Save both modes. At least one stays on, otherwise nobody could manage the firewall.
     *
     * @throws \InvalidArgumentException when both would be off
     */
    public static function save(bool $gui, bool $cli): void
    {
        if (! $gui && ! $cli) {
            throw new \InvalidArgumentException('At least one mode must stay on: turning off both GUI and CLI would leave no way to manage LaraFire.');
        }

        FirewallSetting::putValue(self::KEY, [self::GUI => $gui, self::CLI => $cli]);
    }

    public static function set(string $mode, bool $on): void
    {
        $modes = self::current();
        $modes[$mode] = $on;

        self::save($modes[self::GUI], $modes[self::CLI]);
    }

    /**
     * @return array<string, bool>
     */
    private static function stored(): array
    {
        try {
            $value = FirewallSetting::getValue(self::KEY);
        } catch (Throwable) {
            return []; // no database yet (before migrate): the .env decides
        }

        return is_array($value) ? array_intersect_key($value, array_flip(self::ALL)) : [];
    }

    private static function fromConfig(string $mode): bool
    {
        return filter_var(config('firewall.modes.'.$mode, true), FILTER_VALIDATE_BOOLEAN);
    }
}
