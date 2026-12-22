<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Larafire\Database\Factories\FirewallRuleFactory;

class FirewallRule extends Model
{
    /** @use HasFactory<FirewallRuleFactory> */
    use HasFactory;

    public const ACTION_BLOCK = 'block';

    public const ACTION_ALLOW = 'allow';

    public const MATCH_REGEX = 'regex';

    public const MATCH_CONTAINS = 'contains';

    public const MATCH_WILDCARD = 'wildcard';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'group',
        'name',
        'action',
        'match_type',
        'pattern',
        'channels',
        'is_enabled',
        'is_default',
        'sort_order',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'is_enabled' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function newFactory(): FirewallRuleFactory
    {
        return FirewallRuleFactory::new();
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetCache());
        static::deleted(fn () => static::forgetCache());
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(larafire_user_model(), 'created_by');
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    public function scopeForGroup(Builder $query, string $group): Builder
    {
        return $query->where('group', $group);
    }

    /**
     * @return array<string, list<array{action: string, match_type: string, pattern: string, name: string, channels: ?list<string>}>>
     */
    /** @var array<string, list<array<string, mixed>>>|null in-process copy, see FirewallSetting::cached() */
    private static ?array $enabledMemo = null;

    private static float $enabledMemoAt = 0.0;

    public static function cachedEnabledByGroup(): array
    {
        if (self::$enabledMemo !== null && microtime(true) - self::$enabledMemoAt < 2.0) {
            return self::$enabledMemo;
        }

        self::$enabledMemoAt = microtime(true);

        return self::$enabledMemo = Cache::remember('firewall.rules.enabled', 300, function (): array {
            $grouped = [];

            static::query()
                ->enabled()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['group', 'action', 'match_type', 'pattern', 'name', 'channels'])
                ->each(function (self $rule) use (&$grouped): void {
                    $grouped[$rule->group][] = [
                        'action' => $rule->action,
                        'match_type' => $rule->match_type,
                        'pattern' => $rule->pattern,
                        'name' => $rule->name,
                        'channels' => $rule->channelList(),
                    ];
                });

            return $grouped;
        });
    }

    /**
     * The channels this rule is limited to, lower-case; null when it applies to every channel.
     *
     * @return list<string>|null
     */
    public function channelList(): ?array
    {
        $channels = array_values(array_unique(array_filter(array_map(
            static fn ($c): string => strtolower(trim((string) $c)),
            (array) ($this->channels ?? [])
        ))));

        return $channels === [] ? null : $channels;
    }

    /**
     * @param  array{channels?: ?list<string>}  $rule  a cached rule row
     */
    public static function rowAppliesTo(array $rule, ?string $channel): bool
    {
        $channels = $rule['channels'] ?? null;

        return $channel === null || $channels === null || $channels === [] || in_array(strtolower($channel), $channels, true);
    }

    public static function forgetCache(): void
    {
        self::$enabledMemo = null;
        FirewallSetting::resetMemo(); // resolved rule configs include the database rules
        Cache::forget('firewall.rules.enabled');
        Cache::forget('firewall.pattern_repair_state');
    }

    /**
     * Compile this rule into a PCRE pattern when possible.
     */
    public function toRegex(): ?string
    {
        return match ($this->match_type) {
            self::MATCH_REGEX => $this->pattern,
            self::MATCH_CONTAINS => '#'.preg_quote($this->pattern, '#').'#i',
            self::MATCH_WILDCARD => null,
            default => null,
        };
    }
}
