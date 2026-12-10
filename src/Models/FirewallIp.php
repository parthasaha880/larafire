<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Larafire\Database\Factories\FirewallIpFactory;

class FirewallIp extends Model
{
    /** @use HasFactory<FirewallIpFactory> */
    use HasFactory;

    public const TYPE_BLACKLIST = 'blacklist';

    public const TYPE_WHITELIST = 'whitelist';

    protected static function newFactory(): FirewallIpFactory
    {
        return FirewallIpFactory::new();
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ip',
        'type',
        'reason',
        'blocked_until',
        'is_manual',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'blocked_until' => 'datetime',
            'is_manual' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(larafire_user_model(), 'created_by');
    }

    public function scopeWhitelist(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_WHITELIST);
    }

    public function scopeBlacklist(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_BLACKLIST);
    }

    public function scopeActiveBlacklist(Builder $query): Builder
    {
        return $query->blacklist()
            ->where(function (Builder $builder): void {
                $builder->whereNull('blocked_until')
                    ->orWhere('blocked_until', '>', now());
            });
    }

    public function isExpired(): bool
    {
        return $this->blocked_until !== null && $this->blocked_until->isPast();
    }
}
