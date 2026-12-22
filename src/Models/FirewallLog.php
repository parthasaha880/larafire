<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Larafire\Database\Factories\FirewallLogFactory;

class FirewallLog extends Model
{
    /** @use HasFactory<FirewallLogFactory> */
    use HasFactory;

    protected static function newFactory(): FirewallLogFactory
    {
        return FirewallLogFactory::new();
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ip',
        'level',
        'middleware',
        'channel',
        'country_code',
        'user_id',
        'url',
        'method',
        'user_agent',
        'request',
        'headers',
        'response_code',
        'fingerprint',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request' => 'array',
            'headers' => 'array',
            'response_code' => 'integer',
        ];
    }

    /**
     * Whether the country_code column exists yet: new code can run before its migration
     * (between Composer and migrate, or on a host that skipped migrate). Checked every 10 minutes.
     */
    public static function hasFingerprintColumn(): bool
    {
        static $known = null;

        if ($known !== null) {
            return $known;
        }

        try {
            $table = (new static)->getTable();

            return $known = (bool) \Illuminate\Support\Facades\Cache::remember(
                'larafire.logs.has_fingerprint',
                now()->addMinutes(10),
                fn (): bool => \Illuminate\Support\Facades\Schema::hasColumn($table, 'fingerprint'),
            );
        } catch (\Throwable) {
            return $known = false;
        }
    }

    public static function hasCountryColumn(): bool
    {
        static $known = null;

        if ($known !== null) {
            return $known;
        }

        try {
            $table = (new static)->getTable();

            return $known = (bool) \Illuminate\Support\Facades\Cache::remember(
                'larafire.logs.has_country_code',
                now()->addMinutes(10),
                fn (): bool => \Illuminate\Support\Facades\Schema::hasColumn($table, 'country_code'),
            );
        } catch (\Throwable) {
            return $known = false;
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(larafire_user_model());
    }
}
