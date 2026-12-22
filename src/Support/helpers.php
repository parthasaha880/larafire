<?php

use Larafire\Support\FirewallAccess;
use Larafire\Support\UiLayout;

if (! function_exists('larafire_locale')) {
    /**
     * Language of the LaraFire admin: the one chosen in Settings, else FIREWALL_LOCALE, else
     * English. "auto" follows the host app's locale when LaraFire has it.
     */
    function larafire_locale(): string
    {
        static $resolving = false;

        if ($resolving) {
            return \Larafire\Support\Languages::DEFAULT;
        }

        // Once per request (the container is per request, also under Octane).
        if (app()->bound('larafire.locale')) {
            return (string) app('larafire.locale');
        }

        $resolving = true;

        try {
            $chosen = null;

            try {
                $stored = \Larafire\Models\FirewallSetting::getValue('locale');
                $chosen = is_array($stored) ? ($stored['value'] ?? null) : null;
            } catch (\Throwable) {
                // Settings table not migrated yet.
            }

            $chosen = $chosen ?: config('firewall.languages.default', 'en');

            if (strtolower((string) $chosen) === 'auto') {
                $chosen = app()->getLocale();
            }

            $locale = \Larafire\Support\Languages::normalize((string) $chosen) ?? \Larafire\Support\Languages::DEFAULT;
            app()->instance('larafire.locale', $locale);

            return $locale;
        } finally {
            $resolving = false;
        }
    }
}

if (! function_exists('larafire_t')) {
    /**
     * Translate LaraFire UI text. The English text is the key; :placeholders are replaced
     * after translation. Untranslated text stays English.
     *
     * @param  array<string, scalar|null>  $replace
     */
    function larafire_t(string $text, array $replace = []): string
    {
        $locale = larafire_locale();
        $line = $locale === 'en' ? $text : (\Larafire\Support\Languages::dictionary($locale)[$text] ?? $text);

        if ($replace === []) {
            return $line;
        }

        $pairs = [];
        foreach ($replace as $key => $value) {
            $pairs[':'.$key] = (string) $value;
        }

        // One pass, longest key first: a replaced value is never replaced again.
        return strtr($line, $pairs);
    }
}

if (! function_exists('larafire_rtl')) {
    /** True for right-to-left languages (Arabic, Urdu). */
    function larafire_rtl(): bool
    {
        return \Larafire\Support\Languages::isRtl(larafire_locale());
    }
}

if (! function_exists('larafire_dir')) {
    function larafire_dir(): string
    {
        return larafire_rtl() ? 'rtl' : 'ltr';
    }
}

if (! function_exists('larafire_is_bangla_locale')) {
    /**
     * Bangla digits when the LaraFire admin is shown in Bengali. Never requires a host helper.
     */
    function larafire_is_bangla_locale(): bool
    {
        return larafire_locale() === 'bn';
    }
}

if (! function_exists('is_bangla_locale')) {
    /**
     * Safe polyfill for hosts that do not ship is_bangla_locale().
     * If the host already defines it, that implementation wins.
     */
    function is_bangla_locale(): bool
    {
        return larafire_is_bangla_locale();
    }
}

if (! function_exists('larafire_number')) {
    function larafire_number(int|float|string|null $value, int $decimals = 0): string
    {
        if ($value === null || $value === '') {
            return larafire_is_bangla_locale() ? '০' : '0';
        }

        $formatted = number_format((float) $value, $decimals);

        if (! larafire_is_bangla_locale() || ! config('firewall.languages.native_digits', true)) {
            return $formatted;
        }

        return strtr($formatted, [
            '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪',
            '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯',
        ]);
    }
}

if (! function_exists('larafire_compact_number')) {
    /**
     * Short count for stat tiles: 950, 12.4K, 1.1M (the full number belongs in a title attribute).
     */
    function larafire_compact_number(int|float|null $value): string
    {
        $value = (float) ($value ?? 0);

        if (abs($value) < 1000) {
            return larafire_number($value);
        }

        $units = ['K', 'M', 'B', 'T'];
        $unit = -1;

        while (abs($value) >= 1000 && $unit < count($units) - 1) {
            $value /= 1000;
            $unit++;
        }

        $decimals = fmod(round($value, 1), 1.0) !== 0.0 ? 1 : 0;

        return larafire_number(round($value, $decimals), $decimals).$units[$unit];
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

if (! function_exists('larafire_ui')) {
    function larafire_ui(): UiLayout
    {
        return app(UiLayout::class);
    }
}

if (! function_exists('larafire_layout')) {
    /**
     * Blade view name for Firewall page @extends (usually firewall::layouts.master).
     */
    function larafire_layout(): string
    {
        return 'firewall::layouts.master';
    }

}

if (! function_exists('larafire_actions')) {
    /**
     * CSS classes for a horizontal button/action row on any host theme.
     */
    function larafire_actions(): string
    {
        return larafire_ui()->actionsClass();
    }
}

if (! function_exists('larafire_grid')) {
    function larafire_grid(): string
    {
        return larafire_ui()->gridClass();
    }
}

if (! function_exists('larafire_col')) {
    function larafire_col(int $span = 12, ?int $md = null): string
    {
        return larafire_ui()->colClass($span, $md);
    }
}

if (! function_exists('larafire_icon')) {
    function larafire_icon(string $icon): string
    {
        return larafire_ui()->icon($icon);
    }
}

if (! function_exists('larafire_uses_host_ui')) {
    /**
     * True when Firewall pages inherit host chrome/components.
     */
    function larafire_uses_host_ui(): bool
    {
        return larafire_ui()->usesHostChrome();
    }
}

if (! function_exists('larafire_level_badge_class')) {
    /**
     * Readable severity badge classes on Foundation + Bootstrap hosts.
     * Avoid solid bg-danger/bg-warning alone — Foundation .badge keeps muted text.
     */
    function larafire_level_badge_class(?string $level): string
    {
        return match (strtolower((string) $level)) {
            'high', 'critical' => 'badge-danger bg-danger-subtle text-danger',
            'low' => 'badge-secondary bg-secondary-subtle text-secondary',
            'monitor' => 'badge-info bg-info-subtle text-info',
            default => 'badge-warning bg-warning-subtle text-warning',
        };
    }
}

if (! function_exists('larafire_logo_src')) {
    /**
     * LaraFire logo URL: a published copy (php artisan vendor:publish --tag=larafire-assets) when
     * present, otherwise the 3 KB package file inlined as a data URI (no route or publish needed).
     */
    function larafire_logo_src(): string
    {
        static $src = null;

        if ($src !== null) {
            return $src;
        }

        if (is_file(public_path('vendor/larafire/LaraFireLogo.avif'))) {
            return $src = asset('vendor/larafire/LaraFireLogo.avif');
        }

        $file = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.'image'.DIRECTORY_SEPARATOR.'LaraFireLogo.avif';
        $bytes = is_file($file) ? (string) file_get_contents($file) : '';

        return $src = $bytes !== '' ? 'data:image/avif;base64,'.base64_encode($bytes) : '';
    }
}

if (! function_exists('larafire_host_css')) {
    /**
     * Bootstrap grid + utilities used by LaraFire's views, scoped to .larafire-ui
     * (generated by bin/build-host-css.php). Inlined by layouts/master in host layouts.
     */
    function larafire_host_css(): string
    {
        static $css = null;

        if ($css !== null) {
            return $css;
        }

        $file = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.'css'.DIRECTORY_SEPARATOR.'larafire-host.css';

        // Strip "</" so the inlined CSS can never close the surrounding <style> element.
        return $css = is_file($file) ? str_replace('</', '<\/', (string) file_get_contents($file)) : '';
    }
}

if (! function_exists('larafire_host_js')) {
    /**
     * Stand-in for Bootstrap's data-bs-* behaviours on hosts without Bootstrap JS.
     * Inlined by layouts/master in host layouts; does nothing when window.bootstrap exists.
     */
    function larafire_host_js(): string
    {
        static $js = null;

        if ($js !== null) {
            return $js;
        }

        $file = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.'js'.DIRECTORY_SEPARATOR.'larafire-host.js';

        return $js = is_file($file) ? str_replace('</', '<\/', (string) file_get_contents($file)) : '';
    }
}

if (! function_exists('larafire_logo_png_path')) {
    /**
     * PNG copy of the logo, for places that cannot show AVIF: the mPDF report and emails.
     */
    function larafire_logo_png_path(): ?string
    {
        $file = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.'image'.DIRECTORY_SEPARATOR.'LaraFireLogo.png';

        return is_file($file) ? $file : null;
    }
}

if (! function_exists('larafire_logo_png_src')) {
    /**
     * The PNG logo as a data: URI (print view and mPDF). Email clients block data: images,
     * so the report email embeds the file instead (see FirewallReportMail).
     */
    function larafire_logo_png_src(): string
    {
        static $src = null;

        if ($src !== null) {
            return $src;
        }

        $file = larafire_logo_png_path();

        return $src = $file !== null ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($file)) : '';
    }
}

if (! function_exists('larafire_echarts_src')) {
    /**
     * ECharts script URL — offline-first.
     *
     * Order: config override → published/public file → packaged route → CDN last resort.
     */
    function larafire_echarts_src(): string
    {
        $configured = trim((string) config('firewall.ui.echarts_src', ''));
        if ($configured !== '') {
            return $configured;
        }

        $candidates = [
            'vendor/larafire/echarts.min.js',
            'assets/js/vendor/visualization/echarts/echarts.min.js',
            'assets/vendor/echarts/echarts.min.js',
            'vendor/echarts/echarts.min.js',
        ];

        foreach ($candidates as $relative) {
            if (is_file(public_path($relative))) {
                return asset($relative);
            }
        }

        $packageFile = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.'js'.DIRECTORY_SEPARATOR.'echarts.min.js';

        if (is_file($packageFile)) {
            try {
                return route('larafire.assets.echarts');
            } catch (\Throwable) {
                // Routes may be unavailable during early boot; fall through.
            }
        }

        return 'https://cdn.jsdelivr.net/npm/echarts@5.5.1/dist/echarts.min.js';
    }
}



