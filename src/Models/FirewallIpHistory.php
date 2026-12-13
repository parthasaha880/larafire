<?php

namespace Larafire\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One change to an IP list entry. Append-only: rows are written by FirewallIp's model events
 * and can never be edited or deleted through the model (only larafire:removefakedata clears
 * the demo rows, with a query, together with the demo entries themselves).
 */
class FirewallIpHistory extends Model
{
    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_DELETED = 'deleted';

    public const ACTION_RESTORED = 'restored';

    public const SOURCE_ADMIN = 'admin';

    public const SOURCE_CONSOLE = 'console';

    public const SOURCE_AUTO = 'auto-block';

    /** Fields worth showing in a change list. */
    private const TRACKED = ['ip', 'type', 'reason', 'blocked_until', 'is_manual'];

    public const UPDATED_AT = null;

    /** Set while LaraFire itself changes the lists (auto-block), see withSource(). */
    private static ?string $sourceOverride = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'firewall_ip_id',
        'ip',
        'type',
        'action',
        'changes',
        'snapshot',
        'source',
        'user_id',
        'user_name',
        'user_ip',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static fn (): never => throw new LogicException('IP history is read-only.'));
        static::deleting(static fn (): never => throw new LogicException('IP history is read-only.'));
    }

    public static function record(FirewallIp $entry, string $action): ?self
    {
        $changes = null;

        if ($action === self::ACTION_UPDATED) {
            $changes = [];

            foreach (array_intersect(array_keys($entry->getChanges()), self::TRACKED) as $field) {
                $old = self::plain($entry->getOriginal($field));
                $new = self::plain($entry->getAttribute($field));

                if ($old !== $new) {
                    $changes[$field] = ['old' => $old, 'new' => $new];
                }
            }

            if ($changes === []) {
                return null; // only updated_at moved
            }
        }

        $source = self::$sourceOverride ?? (app()->runningInConsole() ? self::SOURCE_CONSOLE : self::SOURCE_ADMIN);
        // An auto-block is LaraFire's decision, not the (possibly logged-in) visitor's.
        $user = $source === self::SOURCE_AUTO ? ['id' => null, 'name' => null] : self::actor();

        try {
            return static::query()->create([
                'firewall_ip_id' => $entry->getKey(),
                'ip' => (string) $entry->ip,
                'type' => $entry->type,
                'action' => $action,
                'changes' => $changes,
                'snapshot' => collect(self::TRACKED)->mapWithKeys(fn (string $f): array => [$f => self::plain($entry->getAttribute($f))])->all(),
                'source' => $source,
                'user_id' => $user['id'],
                'user_name' => $user['name'],
                'user_ip' => $source === self::SOURCE_ADMIN ? request()?->ip() : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // History must never break blocking (e.g. migrations not run yet).
            report($e);

            return null;
        }
    }

    /**
     * Run $callback with every history row it writes attributed to $source.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withSource(string $source, callable $callback): mixed
    {
        $previous = self::$sourceOverride;
        self::$sourceOverride = $source;

        try {
            return $callback();
        } finally {
            self::$sourceOverride = $previous;
        }
    }

    public function scopeForIp(Builder $query, string $ip): Builder
    {
        return $query->where('ip', $ip);
    }

    /** Who made the change, for the history table. */
    public function actorLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_AUTO => 'Auto-block',
            self::SOURCE_CONSOLE => 'Command line'.($this->user_name ? ' ('.$this->user_name.')' : ''),
            default => $this->user_name ?: ($this->user_id ? 'User #'.$this->user_id : 'Admin'),
        };
    }

    /**
     * @return array{id: mixed, name: ?string}
     */
    private static function actor(): array
    {
        try {
            $user = auth()->user();
        } catch (\Throwable) {
            $user = null;
        }

        if ($user === null) {
            return ['id' => null, 'name' => null];
        }

        $name = $user->name ?? $user->email ?? null;

        return ['id' => $user->getAuthIdentifier(), 'name' => $name !== null ? (string) $name : null];
    }

    private static function plain(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i');
        }

        return $value;
    }
}
