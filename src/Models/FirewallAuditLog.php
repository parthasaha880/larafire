<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Larafire\Support\FirewallSchema;

/**
 * Who changed what in LaraFire: rules, settings, IP lists, incidents, lockdown, backups.
 *
 * Tamper-evident: every entry stores an HMAC (keyed with APP_KEY) over its own content and the
 * previous entry's hash. Editing, deleting or inserting an entry in the database breaks the chain,
 * which verify() and `php artisan larafire:audit --verify` report. Entries are never updated.
 */
class FirewallAuditLog extends Model
{
    use Concerns\BelongsToTenant;

    /** A tenant sees only its own entries (the hash chain spans every tenant). */
    protected static bool $tenantSeesShared = false;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'user_id', 'user_name', 'action', 'subject_type', 'subject_id', 'summary',
        'before', 'after', 'ip', 'previous_hash', 'hash', 'created_at', 'tenant_id',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** Values under these keys are never stored in clear. */
    private const SECRET_KEYS = '/pass(word)?|secret|token|api_?key|webhook|bot_token|signing/i';

    private static int $paused = 0;

    /**
     * Record a change. Never throws: an audit failure must not undo the change itself.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function record(string $action, string $summary, ?string $subjectType = null, string|int|null $subjectId = null, ?array $before = null, ?array $after = null): ?self
    {
        if (self::$paused > 0 || ! FirewallSchema::ready()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($action, $summary, $subjectType, $subjectId, $before, $after): self {
                $user = null;
                $ip = null;
                $api = false;
                $mcp = false;

                try {
                    $user = auth()->user();
                    $request = app()->bound('request') ? request() : null;
                    $api = (bool) $request?->attributes->get('larafire.api');
                    $mcp = (bool) $request?->attributes->get('larafire.mcp');
                    $ip = $api || ! app()->runningInConsole() ? $request?->ip() : null;
                } catch (\Throwable) {
                    // No auth or request (queue, console).
                }

                $previous = static::query()->allTenants()->latest('id')->lockForUpdate()->value('hash');

                $entry = new static([
                    'user_id' => $user?->getAuthIdentifier(),
                    'user_name' => $user !== null ? mb_substr((string) ($user->name ?? $user->email ?? ('#'.$user->getAuthIdentifier())), 0, 255) : ($mcp ? 'mcp' : ($api ? 'api' : (app()->runningInConsole() ? 'console' : 'system'))),
                    'action' => mb_substr($action, 0, 50),
                    'subject_type' => $subjectType,
                    'subject_id' => $subjectId !== null ? (string) $subjectId : null,
                    'summary' => mb_substr($summary, 0, 500),
                    'before' => $before !== null ? self::roundTrip(self::mask($before)) : null,
                    'after' => $after !== null ? self::roundTrip(self::mask($after)) : null,
                    'ip' => $ip,
                    'previous_hash' => $previous,
                    'created_at' => now()->startOfSecond(),
                ]);
                $entry->hash = $entry->computeHash();
                $entry->save();

                return $entry;
            });
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Run $callback without per-model entries (bulk work records one entry itself).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function quietly(callable $callback): mixed
    {
        self::$paused++;

        try {
            return $callback();
        } finally {
            self::$paused--;
        }
    }

    public function computeHash(): string
    {
        $payload = json_encode([
            $this->previous_hash,
            $this->user_id === null ? null : (string) $this->user_id,
            $this->user_name,
            $this->action,
            $this->subject_type,
            $this->subject_id,
            $this->summary,
            self::canonical($this->before),
            self::canonical($this->after),
            $this->ip,
            $this->created_at?->format('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $key = (string) config('app.key');

        return hash_hmac('sha256', (string) $payload, 'larafire-audit|'.($key !== '' ? $key : 'larafire'));
    }

    /**
     * Walk the chain from the first entry.
     *
     * @return array{ok: bool, checked: int, broken_at: ?int, reason: ?string}
     */
    public static function verify(): array
    {
        $previous = null;
        $checked = 0;

        foreach (static::query()->allTenants()->orderBy('id')->lazyById(500) as $entry) {
            $checked++;

            if ($entry->previous_hash !== $previous) {
                return ['ok' => false, 'checked' => $checked, 'broken_at' => (int) $entry->id, 'reason' => 'An entry before this one was removed or added.'];
            }

            if (! hash_equals($entry->computeHash(), (string) $entry->hash)) {
                return ['ok' => false, 'checked' => $checked, 'broken_at' => (int) $entry->id, 'reason' => 'This entry was changed after it was written.'];
            }

            $previous = $entry->hash;
        }

        return ['ok' => true, 'checked' => $checked, 'broken_at' => null, 'reason' => null];
    }

    /**
     * Only the keys that changed between two snapshots.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function diff(array $before, array $after): array
    {
        $old = [];
        $new = [];

        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            $a = $before[$key] ?? null;
            $b = $after[$key] ?? null;

            if (self::canonical($a) !== self::canonical($b)) {
                $old[$key] = $a;
                $new[$key] = $b;
            }
        }

        return [$old, $new];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function mask(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEYS, $key) === 1 && $value !== null && $value !== '' && ! is_bool($value)) {
                $values[$key] = is_array($value) ? self::mask($value) : '••••••';
            } elseif (is_array($value)) {
                $values[$key] = self::mask($value);
            }
        }

        return $values;
    }

    /**
     * The values as they will read back from the JSON column (dates as strings, 1.0 as 1), so the
     * hash written now is the hash computed when verifying.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function roundTrip(array $values): array
    {
        $decoded = json_decode((string) json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** JSON with sorted keys, so the hash does not depend on key order after a round trip. */
    private static function canonical(mixed $value): string
    {
        $sort = static function (mixed $v) use (&$sort): mixed {
            if (! is_array($v)) {
                return $v;
            }

            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map($sort, $v);
        };

        return (string) json_encode($sort($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(larafire_user_model(), 'user_id');
    }
}
