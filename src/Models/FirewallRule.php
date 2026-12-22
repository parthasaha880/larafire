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
    use Concerns\BelongsToTenant;
    use HasFactory;

    /** A tenant sees the shared rules and its own. */
    protected static bool $tenantSeesShared = true;

    public const ACTION_BLOCK = 'block';

    public const ACTION_ALLOW = 'allow';

    /** Record the request and let it through. */
    public const ACTION_LOG = 'log';

    /** Browser check (proof of work, or the CAPTCHA when one is set up). */
    public const ACTION_CHALLENGE = 'challenge';

    /** Always the CAPTCHA; the proof of work when no CAPTCHA keys are set. */
    public const ACTION_CAPTCHA = 'captcha';

    public const ACTION_RATE_LIMIT = 'rate_limit';

    /** Block and put the IP on the block list for a while. */
    public const ACTION_BAN = 'ban';

    /** Add the rule's points to the request's anomaly score; blocked once the score reaches the threshold (as in OWASP CRS). */
    public const ACTION_SCORE = 'score';

    /** Rules with conditions (IP, country, path, header, …) run by the Custom rules check. */
    public const GROUP_CUSTOM = 'custom';

    /** Actions a custom rule can take. Pattern rules of the built-in checks only block or allow. */
    public const CUSTOM_ACTIONS = ['allow', 'block', 'log', 'challenge', 'captcha', 'rate_limit', 'ban', 'score'];

    /** Option keys that record where an imported rule came from (OWASP CRS, a rule feed); kept when the rule is edited. */
    public const SOURCE_KEYS = ['source', 'source_id', 'source_version', 'paranoia', 'tags'];

    /** Groups whose database rules a check reads (their patterns or lists), and custom rules. */
    public const RULE_GROUPS = ['custom', 'sqli', 'xss', 'lfi', 'php', 'session', 'rfi', 'url', 'bot', 'agent', 'referrer', 'swear'];

    public const SEVERITIES = ['low', 'medium', 'high'];

    public const MATCH_REGEX = 'regex';

    public const MATCH_CONTAINS = 'contains';

    public const MATCH_WILDCARD = 'wildcard';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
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
        'description',
        'conditions',
        'options',
        'severity',
        'starts_at',
        'expires_at',
        'hits',
        'last_hit_at',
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
            'conditions' => 'array',
            'options' => 'array',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_hit_at' => 'datetime',
            'hits' => 'integer',
        ];
    }

    protected static function newFactory(): FirewallRuleFactory
    {
        return FirewallRuleFactory::new();
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetCache());

        // Editing an imported rule in the form keeps where it came from, so updates still find it.
        static::saving(function (self $rule): void {
            $old = $rule->exists ? $rule->getOriginal('options') : null;
            if (! is_array($old) || ! isset($old['source'])) {
                return;
            }

            $options = is_array($rule->options) ? $rule->options : [];
            foreach (self::SOURCE_KEYS as $key) {
                if (! array_key_exists($key, $options) && array_key_exists($key, $old)) {
                    $options[$key] = $old[$key];
                }
            }
            $rule->options = $options;
        });
        static::deleted(fn () => static::forgetCache());

        // Version history: every change is an audit entry with the whole rule before and after.
        static::created(fn (self $rule) => FirewallAuditLog::record('rule.created', 'Rule created: '.$rule->name, 'rule', $rule->getKey(), null, $rule->snapshot()));
        static::updated(function (self $rule): void {
            $before = $rule->snapshot(true);
            $after = $rule->snapshot();

            if (json_encode($before) !== json_encode($after)) {
                FirewallAuditLog::record('rule.updated', 'Rule changed: '.$rule->name, 'rule', $rule->getKey(), $before, $after);
            }
        });
        static::deleted(fn (self $rule) => FirewallAuditLog::record('rule.deleted', 'Rule deleted: '.$rule->name, 'rule', $rule->getKey(), $rule->snapshot(), null));
    }

    /** Fields a version of a rule consists of (not its hit counter). */
    public const VERSIONED = [
        'group', 'name', 'description', 'action', 'match_type', 'pattern', 'conditions', 'options',
        'severity', 'channels', 'is_enabled', 'sort_order', 'starts_at', 'expires_at',
    ];

    /**
     * The rule's versioned fields; with $original, as they were before the pending save.
     *
     * @return array<string, mixed>
     */
    public function snapshot(bool $original = false): array
    {
        $values = [];

        foreach (self::VERSIONED as $field) {
            if (! $original && ! array_key_exists($field, $this->attributes)) {
                continue;
            }

            $value = $original ? $this->getOriginal($field) : $this->getAttribute($field);
            $values[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;
        }

        if ($original) {
            $values = array_intersect_key($values, $this->snapshot());
        }

        return $values;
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

    private static string $enabledMemoKey = '';

    public static function cachedEnabledByGroup(): array
    {
        // Per tenant (shared rules plus the tenant's own) when multi-tenant support is on.
        $suffix = \Larafire\Support\Tenancy::cacheSuffix();

        if (self::$enabledMemo !== null && self::$enabledMemoKey === $suffix && microtime(true) - self::$enabledMemoAt < 2.0) {
            return self::$enabledMemo;
        }

        self::$enabledMemoAt = microtime(true);
        self::$enabledMemoKey = $suffix;

        $engine = \Larafire\Support\FirewallSchema::ready();
        $columns = ['id', 'group', 'action', 'match_type', 'pattern', 'name', 'channels'];

        if ($engine) {
            array_push($columns, 'conditions', 'options', 'severity', 'starts_at', 'expires_at');
        }

        return self::$enabledMemo = Cache::remember('firewall.rules.enabled.v2'.$suffix, 300, function () use ($columns, $engine): array {
            $grouped = [];

            static::query()
                ->forTraffic()
                ->enabled()
                // Expired rules never come back; rules that start later are kept and wait (see isLive()).
                ->when($engine, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now())))
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get($columns)
                ->each(function (self $rule) use (&$grouped, $engine): void {
                    $grouped[$rule->group][] = [
                        'id' => (int) $rule->id,
                        'action' => $rule->action,
                        'match_type' => $rule->match_type,
                        'pattern' => $rule->pattern,
                        'name' => $rule->name,
                        'channels' => $rule->channelList(),
                        'conditions' => $engine ? $rule->conditions : null,
                        'options' => $engine ? (array) ($rule->options ?? []) : [],
                        'severity' => $engine ? $rule->severity : null,
                        'starts_at' => $engine ? $rule->starts_at?->getTimestamp() : null,
                        'expires_at' => $engine ? $rule->expires_at?->getTimestamp() : null,
                    ];
                });

            return $grouped;
        });
    }

    /**
     * Whether a cached rule row is in force now: inside its start / expiry window.
     *
     * @param  array<string, mixed>  $rule
     */
    public static function isLive(array $rule, ?int $now = null): bool
    {
        $now ??= time();

        if (! empty($rule['starts_at']) && (int) $rule['starts_at'] > $now) {
            return false;
        }

        return empty($rule['expires_at']) || (int) $rule['expires_at'] > $now;
    }

    /**
     * Count a match: hits and the time of the last one. Never breaks the request.
     */
    public static function recordHit(int $id): void
    {
        if ($id <= 0 || ! \Larafire\Support\FirewallSchema::ready()) {
            return;
        }

        try {
            // A query, not the model: the rule cache stays as it is.
            static::query()->whereKey($id)->toBase()->update([
                'hits' => \Illuminate\Support\Facades\DB::raw('hits + 1'),
                'last_hit_at' => now(),
            ]);
        } catch (\Throwable) {
            // Counting is best effort.
        }
    }

    public function isCustom(): bool
    {
        return $this->group === self::GROUP_CUSTOM;
    }

    /** Scheduled: active, waiting to start, or expired. */
    public function scheduleState(): string
    {
        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return 'expired';
        }

        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return 'scheduled';
        }

        return 'active';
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
        Cache::forget('firewall.rules.enabled.v2');
        \Larafire\Support\Tenancy::bump(); // every tenant's copy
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
