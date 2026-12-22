<?php

namespace Larafire\Services;

use Illuminate\Support\Facades\DB;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallSetting;
use Larafire\Support\LarafireVersion;

/**
 * A backup of LaraFire's configuration: settings, rules and IP lists, as one JSON file (Settings →
 * Backup, `php artisan larafire:backup`). Logs are not part of it. Secrets in settings stay
 * encrypted with the app's APP_KEY: they restore on the same app (or one with the same key).
 */
final class FirewallBackup
{
    public const FORMAT = 'larafire-backup';

    /** Settings that belong to one server and never travel with a backup. */
    private const LOCAL_KEYS = ['lockdown', 'updates.state', 'updates.check', 'api'];

    public function __construct(private readonly FirewallRuleTransfer $rules) {}

    /**
     * @return array<string, mixed>
     */
    public function export(): array
    {
        $settings = FirewallSetting::query()->orderBy('key')->get(['key', 'value'])
            ->reject(fn (FirewallSetting $s): bool => $this->isLocal((string) $s->key))
            ->mapWithKeys(fn (FirewallSetting $s): array => [(string) $s->key => $s->value])
            ->all();

        $ips = FirewallIp::query()
            ->where(fn ($q) => $q->whereNull('blocked_until')->orWhere('blocked_until', '>', now()))
            ->orderBy('id')
            ->get(array_merge(['ip', 'type', 'reason', 'blocked_until', 'is_manual'], \Larafire\Support\Tenancy::appliesTo(new FirewallIp) ? ['tenant_id'] : []))
            ->map(fn (FirewallIp $ip): array => array_filter(['tenant_id' => $ip->getAttribute('tenant_id')]) + [
                'ip' => $ip->ip,
                'type' => $ip->type,
                'reason' => $ip->reason,
                'blocked_until' => $ip->blocked_until?->format(DATE_ATOM),
                'is_manual' => (bool) $ip->is_manual,
            ])->all();

        return [
            'format' => self::FORMAT,
            'version' => 1,
            'larafire' => LarafireVersion::current(),
            'app' => (string) config('app.name'),
            'created_at' => now()->toIso8601String(),
            'settings' => $settings,
            'rules' => $this->rules->export()['rules'],
            'ips' => $ips,
        ];
    }

    /**
     * Restore a backup. Settings are replaced; rules and IPs are added (existing ones are kept).
     *
     * @param  array<string, mixed>  $data
     * @return array{settings: int, rules: array{created: int, skipped: int, invalid: int}, ips: int}
     */
    public function restore(array $data): array
    {
        if (($data['format'] ?? null) !== self::FORMAT) {
            throw new \InvalidArgumentException('This is not a LaraFire backup file.');
        }

        $settingsCount = 0;
        $ipCount = 0;

        $rules = FirewallAuditLog::quietly(function () use ($data, &$settingsCount, &$ipCount): array {
            DB::transaction(function () use ($data, &$settingsCount, &$ipCount): void {
                foreach ((array) ($data['settings'] ?? []) as $key => $value) {
                    if (! is_string($key) || $key === '' || strlen($key) > 191 || $this->isLocal($key) || ! is_array($value)) {
                        continue;
                    }

                    FirewallSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
                    $settingsCount++;
                }

                foreach ((array) ($data['ips'] ?? []) as $row) {
                    $ip = is_array($row) ? trim((string) ($row['ip'] ?? '')) : '';
                    $type = is_array($row) ? (string) ($row['type'] ?? '') : '';

                    if (! \Larafire\Support\Security\IpRangeSet::isIpOrRange($ip) || ! in_array($type, [FirewallIp::TYPE_BLACKLIST, FirewallIp::TYPE_WHITELIST], true)) {
                        continue;
                    }

                    $until = null;
                    try {
                        $until = ! empty($row['blocked_until']) ? \Illuminate\Support\Carbon::parse((string) $row['blocked_until']) : null;
                    } catch (\Throwable) {
                        // Bad date: no end.
                    }

                    // A central restore keeps each entry's tenant; a tenant's restore makes them its own.
                    $tenant = \Larafire\Support\Tenancy::appliesTo(new FirewallIp) && \Larafire\Support\Tenancy::current() === null
                        ? ['tenant_id' => isset($row['tenant_id']) ? mb_substr((string) $row['tenant_id'], 0, 100) : null] : [];
                    $ip = FirewallIp::query()->firstOrCreate(['ip' => $ip, 'type' => $type] + $tenant, [
                        'reason' => isset($row['reason']) ? mb_substr((string) $row['reason'], 0, 255) : 'Restored from backup',
                        'blocked_until' => $until,
                        'is_manual' => (bool) ($row['is_manual'] ?? true),
                    ]);
                    $ipCount += $ip->wasRecentlyCreated ? 1 : 0;
                }
            });

            return $this->rules->import(['rules' => (array) ($data['rules'] ?? [])], auth()->id(), true);
        });

        FirewallSetting::forgetCache();
        \Larafire\Models\FirewallRule::forgetCache();
        app(FirewallService::class)->clearIpCache();

        FirewallAuditLog::record('backup.restored', sprintf('Backup restored: %d settings, %d rules added, %d IPs added', $settingsCount, $rules['created'], $ipCount), 'backup', null, null, [
            'created_at' => $data['created_at'] ?? null, 'larafire' => $data['larafire'] ?? null,
        ]);

        return ['settings' => $settingsCount, 'rules' => $rules, 'ips' => $ipCount];
    }

    private function isLocal(string $key): bool
    {
        foreach (self::LOCAL_KEYS as $local) {
            if ($key === $local || str_starts_with($key, $local.'.')) {
                return true;
            }
        }

        return false;
    }
}
