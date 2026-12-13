<?php

namespace Larafire\Support;

/**
 * Languages the LaraFire admin can be shown in. Translations live in lang/translations/{code}.json
 * (English text => translation); a missing entry falls back to English. Hosts can add or
 * override entries in lang/vendor/larafire/{code}.json.
 */
final class Languages
{
    /**
     * code => [English name, native name, right-to-left, Carbon locale].
     *
     * @var array<string, array{0: string, 1: string, 2: bool, 3: string}>
     */
    public const ALL = [
        'en' => ['English', 'English', false, 'en'],
        'zh-CN' => ['Chinese (Simplified)', '简体中文', false, 'zh_CN'],
        'es' => ['Spanish', 'Español', false, 'es'],
        'ar' => ['Arabic', 'العربية', true, 'ar'],
        'fr' => ['French', 'Français', false, 'fr'],
        'pt' => ['Portuguese', 'Português', false, 'pt'],
        'de' => ['German', 'Deutsch', false, 'de'],
        'ja' => ['Japanese', '日本語', false, 'ja'],
        'ru' => ['Russian', 'Русский', false, 'ru'],
        'hi' => ['Hindi', 'हिन्दी', false, 'hi'],
        'bn' => ['Bengali', 'বাংলা', false, 'bn'],
        'ur' => ['Urdu', 'اردو', true, 'ur'],
        'id' => ['Indonesian', 'Bahasa Indonesia', false, 'id'],
        'ko' => ['Korean', '한국어', false, 'ko'],
        'it' => ['Italian', 'Italiano', false, 'it'],
        'tr' => ['Turkish', 'Türkçe', false, 'tr'],
        'vi' => ['Vietnamese', 'Tiếng Việt', false, 'vi'],
        'th' => ['Thai', 'ไทย', false, 'th'],
        'nl' => ['Dutch', 'Nederlands', false, 'nl'],
        'pl' => ['Polish', 'Polski', false, 'pl'],
    ];

    public const DEFAULT = 'en';

    /** The supported code for $code (case-insensitive; "zh", "zh_CN", "pt-BR" → zh-CN, pt), or null. */
    public static function normalize(?string $code): ?string
    {
        $code = str_replace('_', '-', strtolower(trim((string) $code)));

        if ($code === '') {
            return null;
        }

        foreach (array_keys(self::ALL) as $known) {
            if (strtolower($known) === $code) {
                return $known;
            }
        }

        $short = explode('-', $code)[0];

        if ($short === 'zh') {
            return 'zh-CN';
        }

        return array_key_exists($short, self::ALL) ? $short : null;
    }

    public static function isRtl(string $code): bool
    {
        return (bool) (self::ALL[$code][2] ?? false);
    }

    public static function carbonLocale(string $code): string
    {
        return self::ALL[$code][3] ?? 'en';
    }

    /**
     * Options for a select: code => "Native (English)".
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::ALL as $code => [$english, $native]) {
            $options[$code] = $english === $native ? $native : $native.' ('.$english.')';
        }

        return $options;
    }

    /** English menu label for a lang/en/menu.php key (e.g. firewall_ips → "IP lists"). */
    public static function menuLabel(string $key): string
    {
        static $menu = null;
        $menu ??= (array) include dirname(__DIR__, 2).'/lang/en/menu.php';

        return (string) ($menu[$key] ?? $key);
    }

    /**
     * English text => translation for $code: package file, then the host's overrides.
     *
     * @return array<string, string>
     */
    public static function dictionary(string $code): array
    {
        static $loaded = [];

        if (isset($loaded[$code])) {
            return $loaded[$code];
        }

        $entries = [];
        $files = [dirname(__DIR__, 2).'/lang/translations/'.$code.'.json'];

        if (function_exists('lang_path')) {
            $files[] = lang_path('vendor/larafire/'.$code.'.json');
        }

        foreach ($files as $file) {
            if (is_file($file)) {
                $json = json_decode((string) file_get_contents($file), true);

                if (is_array($json)) {
                    $entries = array_replace($entries, array_filter($json, static fn ($v): bool => is_string($v) && $v !== ''));
                }
            }
        }

        return $loaded[$code] = $entries;
    }
}
