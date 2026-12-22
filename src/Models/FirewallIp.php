<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Larafire\Database\Factories\FirewallIpFactory;

class FirewallIp extends Model
{
    /** @use HasFactory<FirewallIpFactory> */
    use Concerns\BelongsToTenant;
    use HasFactory;

    /** A tenant sees the shared IP list entries and its own. */
    protected static bool $tenantSeesShared = true;
    use SoftDeletes;

    public const TYPE_BLACKLIST = 'blacklist';

    public const TYPE_WHITELIST = 'whitelist';

    protected static function newFactory(): FirewallIpFactory
    {
        return FirewallIpFactory::new();
    }

    /**
     * Every change lands in the IP history (see FirewallIpHistory). Deleting only soft-deletes,
     * so the entry and its history stay available on the IP history page.
     */
    protected static function booted(): void
    {
        static::created(static fn (self $ip) => FirewallIpHistory::record($ip, FirewallIpHistory::ACTION_CREATED));
        static::updated(static fn (self $ip) => FirewallIpHistory::record($ip, FirewallIpHistory::ACTION_UPDATED));
        static::deleted(static function (self $ip): void {
            if (! $ip->isForceDeleting()) {
                FirewallIpHistory::record($ip, FirewallIpHistory::ACTION_DELETED);
            }
        });
        static::restored(static fn (self $ip) => FirewallIpHistory::record($ip, FirewallIpHistory::ACTION_RESTORED));
    }

    public function histories(): HasMany
    {
        return $this->hasMany(FirewallIpHistory::class, 'firewall_ip_id')->latest('id');
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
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
        return $query->blacklist()->notExpired();
    }

    /** Whitelist entries still in force: permanent, or their "whitelisted until" date is ahead. */
    public function scopeActiveWhitelist(Builder $query): Builder
    {
        return $query->whitelist()->notExpired();
    }

    /** blocked_until is the entry's expiry for both lists (blocked until / whitelisted until). */
    public function scopeNotExpired(Builder $query): Builder
    {
        return $query->where(function (Builder $builder): void {
            $builder->whereNull('blocked_until')
                ->orWhere('blocked_until', '>', now());
        });
    }

    public function isExpired(): bool
    {
        return $this->blocked_until !== null && $this->blocked_until->isPast();
    }
}
