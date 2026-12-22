<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class FirewallSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    /**
     * In-process copy: every rule reads its settings several times per request, and with the
     * database cache store each Cache::get is a query. Short-lived for queue and Octane workers.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $memo = null;

    private static float $memoAt = 0.0;

    private static int $version = 0;

    /** Changes whenever the settings are reloaded, for caches built on them. */
    public static function version(): int
    {
        static::cached();

        return self::$version;
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $settings = static::cached();

        return array_key_exists($key, $settings) ? $settings[$key] : $default;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    public static function putValue(string $key, array $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );

        static::forgetCache();
    }

    /**
     * @return array<string, mixed>
     */
    public static function cached(): array
    {
        if (self::$memo !== null && microtime(true) - self::$memoAt < 2.0) {
            return self::$memo;
        }

        self::$memo = Cache::remember('firewall.settings', 300, function (): array {
            return static::query()
                ->pluck('value', 'key')
                ->all();
        });
        self::$memoAt = microtime(true);
        self::$version++;

        return self::$memo;
    }

    public static function forgetCache(): void
    {
        Cache::forget('firewall.settings');
        self::resetMemo();
    }

    /** Drop the in-process copies (resolved rules included) without touching the shared cache. */
    public static function resetMemo(): void
    {
        self::$memo = null;
    }
}
