<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Larafire\Database\Factories\FirewallLogFactory;

class FirewallLog extends Model
{
    /** @use HasFactory<FirewallLogFactory> */
    use Concerns\BelongsToTenant;
    use HasFactory;

    /** A tenant sees only its own attack logs. */
    protected static bool $tenantSeesShared = false;

    protected static function newFactory(): FirewallLogFactory
    {
        return FirewallLogFactory::new();
    }

    public const STATUS_OPEN = 'open';

    public const STATUS_INVESTIGATING = 'investigating';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_FALSE_POSITIVE = 'false_positive';

    public const STATUSES = ['open', 'investigating', 'resolved', 'false_positive'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'status',
        'status_note',
        'status_by',
        'status_at',
        'rule_id',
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
            'status_at' => 'datetime',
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

    /** Incident status; entries from before incident tracking count as open. */
    public function incidentStatus(): string
    {
        return in_array($this->status, self::STATUSES, true) ? (string) $this->status : self::STATUS_OPEN;
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_OPEN => larafire_t('Open'),
            self::STATUS_INVESTIGATING => larafire_t('Investigating'),
            self::STATUS_RESOLVED => larafire_t('Resolved'),
            self::STATUS_FALSE_POSITIVE => larafire_t('False positive'),
        ];
    }

    /**
     * The custom rules behind a custom-rule entry: the rule itself, or every rule an anomaly
     * score names ("#12 …; #40 …").
     *
     * @return list<int>
     */
    public function customRuleIds(): array
    {
        $detail = is_array($this->request) ? (string) ($this->request['_detail'] ?? '') : '';
        $ids = [];

        if (str_starts_with($detail, 'Anomaly score') && preg_match_all('/(?:: |; )#(\d{1,10}) /', $detail, $found)) {
            $ids = array_map('intval', $found[1]);
        }

        if ($this->rule_id) {
            $ids[] = (int) $this->rule_id;
        }

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(FirewallRule::class, 'rule_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(larafire_user_model());
    }
}
