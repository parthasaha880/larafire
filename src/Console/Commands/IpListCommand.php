<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Models\FirewallIp;
use Larafire\Services\FirewallConfig;

/**
 * The IP lists page in the terminal: the blocklist and the whitelist.
 *
 *   php artisan larafire:iplist                  both lists, entries still in force
 *   php artisan larafire:iplist --type=blocked --expired
 */
class IpListCommand extends Command
{
    use Concerns\HandlesFirewallIps;
    use Concerns\RespectsCliMode;

    protected $signature = 'larafire:iplist
                            {--type=all : all, blocked or allowed}
                            {--search= : Only IPs containing this text}
                            {--expired : Include entries whose time ran out}
                            {--limit=100 : How many entries per list}
                            {--json : Print JSON}';

    protected $description = 'List blocked and whitelisted IPs (the IP lists page)';

    public function handle(FirewallConfig $config): int
    {
        $type = strtolower((string) $this->option('type'));

        if (! in_array($type, ['all', 'blocked', 'allowed'], true)) {
            $this->components->error('--type must be all, blocked or allowed.');

            return self::INVALID;
        }

        $lists = [];
        if ($type !== 'allowed') {
            $lists['blocked'] = $this->entries(FirewallIp::TYPE_BLACKLIST);
        }
        if ($type !== 'blocked') {
            $lists['allowed'] = $this->entries(FirewallIp::TYPE_WHITELIST);
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(array_map(fn ($entries) => $entries->map(fn (FirewallIp $ip) => [
                'ip' => $ip->ip,
                'until' => $ip->blocked_until?->toIso8601String(),
                'expired' => $ip->isExpired(),
                'manual' => (bool) $ip->is_manual,
                'reason' => $ip->reason,
                'added' => $ip->created_at?->toIso8601String(),
            ])->all(), $lists) + ['config_whitelist' => $config->configWhitelist()], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        foreach ($lists as $name => $entries) {
            $this->components->info(($name === 'blocked' ? 'Blocklist' : 'Whitelist').' ('.$entries->count().')');

            if ($entries->isEmpty()) {
                $this->line('  <fg=gray>Empty.</>');
                $this->newLine();

                continue;
            }

            $this->table(['IP', 'Until', 'Added by', 'Reason', 'Added'], $entries->map(fn (FirewallIp $ip) => [
                $ip->ip,
                $ip->blocked_until === null ? 'permanent' : ($ip->isExpired() ? 'expired' : $ip->blocked_until->format('Y-m-d H:i')),
                $ip->is_manual ? 'manual' : 'auto-block',
                \Illuminate\Support\Str::limit((string) $ip->reason, 40),
                $ip->created_at?->format('Y-m-d H:i'),
            ])->all());
        }

        if ($type !== 'blocked' && ($fromEnv = $config->configWhitelist()) !== []) {
            $this->components->twoColumnDetail('Always allowed (FIREWALL_WHITELIST)', implode(', ', $fromEnv));
        }

        $this->line('  <fg=gray>Change: larafire:ipblock / ipunblock / ipallow / ipunallow <ip></>');

        return self::SUCCESS;
    }

    /**
     * @return \Illuminate\Support\Collection<int, FirewallIp>
     */
    private function entries(string $type)
    {
        return FirewallIp::query()
            ->where('type', $type)
            ->when(! $this->option('expired'), fn ($q) => $q->notExpired())
            ->when($this->option('search'), fn ($q, $search) => $q->where('ip', 'like', '%'.$search.'%'))
            ->latest('id')
            ->limit(max(1, min(5000, (int) $this->option('limit'))))
            ->get();
    }
}
