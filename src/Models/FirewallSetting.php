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

        Cache::forget('firewall.settings');
    }

    /**
     * @return array<string, mixed>
     */
    public static function cached(): array
    {
        return Cache::remember('firewall.settings', 300, function (): array {
            return static::query()
                ->pluck('value', 'key')
                ->all();
        });
    }

    public static function forgetCache(): void
    {
        Cache::forget('firewall.settings');
    }
}
