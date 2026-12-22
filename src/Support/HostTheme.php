<?php

namespace Larafire\Support;

use Larafire\Models\FirewallSetting;

/**
 * The host app's colours and font, read from the shadcn-style design tokens that the Laravel starter
 * kits (Vue, React, Livewire) and most Tailwind apps define in resources/css/app.css:
 * --background, --foreground, --primary, --border, --sidebar, --radius, ... in :root and .dark.
 *
 * LaraFire's own layout uses them so its pages look like the rest of the app. Only the token values
 * are copied: the app's stylesheet itself is never loaded, so it cannot clash with LaraFire's pages.
 */
final class HostTheme
{
    /** Tokens LaraFire maps onto its own layout. */
    private const NAMES = [
        'background', 'foreground', 'card', 'card-foreground', 'popover', 'popover-foreground',
        'primary', 'primary-foreground', 'secondary', 'secondary-foreground', 'muted', 'muted-foreground',
        'accent', 'accent-foreground', 'destructive', 'destructive-foreground', 'border', 'input', 'ring', 'radius',
        'sidebar', 'sidebar-background', 'sidebar-foreground', 'sidebar-primary', 'sidebar-primary-foreground',
        'sidebar-accent', 'sidebar-accent-foreground', 'sidebar-border', 'sidebar-ring',
    ];

    /** @var array{light: array<string, string>, dark: array<string, string>, font: ?string}|null */
    private static ?array $tokens = null;

    /**
     * Settings → Appearance, else FIREWALL_UI_THEME (auto | app | larafire). Only for LaraFire's own
     * layout: Foundation and FIREWALL_UI_LAYOUT=host pages already use the app's chrome.
     */
    public static function active(): bool
    {
        try {
            if (app(UiLayout::class)->driver() !== UiLayout::MODE_STANDALONE || ! self::available()) {
                return false;
            }

            return self::wanted();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function wanted(): bool
    {
        $saved = FirewallSetting::getValue('ui.theme');

        if (is_array($saved) && array_key_exists('value', $saved)) {
            return (bool) $saved['value'];
        }

        return strtolower((string) config('firewall.ui.theme', 'auto')) !== 'larafire';
    }

    public static function available(): bool
    {
        $tokens = self::tokens();

        return isset($tokens['light']['background'], $tokens['light']['foreground'], $tokens['light']['primary']);
    }

    /**
     * light | dark | system, from the starter kits' "appearance" cookie.
     */
    public static function appearance(): string
    {
        $value = strtolower((string) (request()->cookie('appearance') ?? $_COOKIE['appearance'] ?? 'system'));

        return in_array($value, ['light', 'dark', 'system'], true) ? $value : 'system';
    }

    /**
     * @return array{light: array<string, string>, dark: array<string, string>, font: ?string}
     */
    public static function tokens(): array
    {
        if (self::$tokens !== null) {
            return self::$tokens;
        }

        $empty = ['light' => [], 'dark' => [], 'font' => null];

        foreach (self::sources() as $css) {
            $parsed = self::parse($css);

            if (isset($parsed['light']['background'], $parsed['light']['primary'])) {
                return self::$tokens = $parsed;
            }
        }

        return self::$tokens = $empty;
    }

    /** For tests. */
    public static function flush(): void
    {
        self::$tokens = null;
    }

    /**
     * The CSS variables block for the layout: the app's tokens, light and dark.
     */
    public static function css(): string
    {
        $tokens = self::tokens();
        $block = static function (array $values): string {
            $out = '';
            foreach ($values as $name => $value) {
                $out .= '--'.$name.':'.$value.';';
            }

            return $out;
        };

        $css = 'html.lf-themed{'.$block($tokens['light']);
        if ($tokens['font'] !== null) {
            $css .= '--lf-font:'.$tokens['font'].';';
        }
        $css .= '}';

        if ($tokens['dark'] !== []) {
            $css .= 'html.lf-themed.dark{'.$block($tokens['dark']).'}';
        }

        return $css;
    }

    /**
     * @return iterable<string>
     */
    private static function sources(): iterable
    {
        $files = (array) config('firewall.ui.theme_css', []);
        $files[] = resource_path('css/app.css');

        foreach ($files as $file) {
            if (is_string($file) && $file !== '' && is_file($file) && filesize($file) < 2_000_000) {
                yield (string) file_get_contents($file);
            }
        }

        // Deployed without resources/: the built stylesheet from the Vite manifest.
        $manifest = public_path('build/manifest.json');

        if (is_file($manifest)) {
            $entries = json_decode((string) file_get_contents($manifest), true);

            foreach ((array) $entries as $entry) {
                foreach (array_merge((array) ($entry['css'] ?? []), str_ends_with((string) ($entry['file'] ?? ''), '.css') ? [$entry['file']] : []) as $css) {
                    $path = public_path('build/'.$css);

                    if (is_file($path) && filesize($path) < 2_000_000) {
                        yield (string) file_get_contents($path);
                    }
                }
            }
        }
    }

    /**
     * @return array{light: array<string, string>, dark: array<string, string>, font: ?string}
     */
    private static function parse(string $css): array
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        $light = [];
        $dark = [];
        $font = null;

        foreach (self::blocks($css) as [$selector, $body]) {
            $selector = trim((string) preg_replace('/\s+/', ' ', $selector));
            $vars = self::variables($body);

            if ($vars === []) {
                continue;
            }

            if (preg_match('/(^|,\s*)(:root|:host|html)(\s*,|$)/', $selector) === 1 && ! str_contains($selector, 'dark')) {
                $light = array_merge($light, array_intersect_key($vars, array_flip(self::NAMES)));
            } elseif (preg_match('/^(\.dark|html\.dark|:root\.dark|\[data-theme=["\']?dark["\']?\])$/', $selector) === 1) {
                $dark = array_merge($dark, array_intersect_key($vars, array_flip(self::NAMES)));
            }

            if (isset($vars['font-sans']) && $font === null) {
                $font = $vars['font-sans'];
            }
        }

        // Tailwind v4 maps "--color-background: var(--background)"; follow nothing else.
        $safe = static fn (array $values): array => array_filter($values, static fn (string $v): bool => self::safeValue($v));

        return ['light' => $safe($light), 'dark' => $safe($dark), 'font' => $font !== null && self::safeValue($font) && ! str_contains($font, 'var(') ? $font : null];
    }

    /**
     * Top-level and @layer / @theme nested rule blocks as [selector, body].
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function blocks(string $css): array
    {
        $blocks = [];
        $length = strlen($css);
        $stack = [];
        $start = 0;

        for ($i = 0; $i < $length; $i++) {
            $char = $css[$i];

            if ($char === '{') {
                $stack[] = [trim(substr($css, $start, $i - $start)), $i + 1];
                $start = $i + 1;
            } elseif ($char === '}') {
                $open = array_pop($stack);

                if ($open !== null) {
                    $body = substr($css, $open[1], $i - $open[1]);
                    // Leaf blocks only: a body without nested rules holds the declarations.
                    if (! str_contains($body, '{')) {
                        $blocks[] = [str_starts_with($open[0], '@theme') ? ':root' : self::lastSelector($open[0]), $body];
                    }
                }

                $start = $i + 1;
            } elseif ($char === ';' && $stack === []) {
                $start = $i + 1;
            }
        }

        return $blocks;
    }

    private static function lastSelector(string $prelude): string
    {
        // "…; .dark" can follow declarations inside a parent block.
        $parts = explode(';', $prelude);

        return trim((string) end($parts));
    }

    /**
     * @return array<string, string>
     */
    private static function variables(string $body): array
    {
        $vars = [];

        if (preg_match_all('/--([a-z0-9-]+)\s*:\s*([^;]+);?/i', $body, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $vars[strtolower($match[1])] = trim((string) preg_replace('/\s+/', ' ', $match[2]));
            }
        }

        return $vars;
    }

    /** Colour, length or font list: nothing that could end the style block or load anything. */
    private static function safeValue(string $value): bool
    {
        return $value !== '' && strlen($value) < 300 && preg_match('/[<>{}\\\\]|url\s*\(|expression|@import/i', $value) !== 1;
    }
}
