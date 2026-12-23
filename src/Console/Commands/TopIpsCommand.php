<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;
use Larafire\Services\FirewallConfig;

class TopIpsCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:topips
                            {--limit=20 : How many IPs to list}
                            {--days= : Only count the last N days (default: all time)}';

    protected $description = 'List the IPs with the most blocked requests (top 20 by default)';

    public function handle(FirewallConfig $config): int
    {
        $limit = (int) $this->option('limit');
        $days = $this->option('days');

        if ($limit < 1 || ($days !== null && (! ctype_digit((string) $days) || (int) $days < 1))) {
            $this->components->error('--limit and --days must be whole numbers, 1 or more.');

            return self::INVALID;
        }

        $query = FirewallLog::query()->whereNotNull('ip');

        if ($days !== null) {
            $query->where('created_at', '>=', now()->subDays((int) $days));
        }

        $rows = (clone $query)
            ->selectRaw("ip, COUNT(*) as hits, SUM(CASE WHEN level = 'high' THEN 1 ELSE 0 END) as high, MAX(created_at) as last_seen")
            ->groupBy('ip')
            ->orderByDesc('hits')
            ->limit($limit)
            ->get();

        $period = $days !== null ? 'last '.(int) $days.' day'.((int) $days === 1 ? '' : 's') : 'all time';

        if ($rows->isEmpty()) {
            $this->components->info('No blocked requests recorded ('.$period.').');

            return self::SUCCESS;
        }

        $ips = $rows->pluck('ip')->all();
        $labels = $config->ruleLabels();

        // The rule each IP triggered most, in one query.
        $topRules = (clone $query)
            ->whereIn('ip', $ips)
            ->selectRaw('ip, middleware, COUNT(*) as hits')
            ->groupBy('ip', 'middleware')
            ->get()
            ->groupBy('ip')
            ->map(fn ($group) => $group->sortByDesc('hits')->first()?->middleware);

        $blocked = FirewallIp::query()->activeBlacklist()->whereIn('ip', $ips)->pluck('ip')->flip();
        $allowed = FirewallIp::query()->activeWhitelist()->whereIn('ip', $ips)->pluck('ip')->flip();
        $fromEnv = array_flip($config->configWhitelist());

        $this->newLine();
        $this->line('  <options=bold>Top '.$rows->count().' IPs by blocked requests</> <fg=gray>('.$period.')</>');

        $this->table(
            ['#', 'IP', 'Blocked requests', 'High', 'Top rule', 'Last seen', 'Status'],
            $rows->values()->map(function ($row, int $i) use ($topRules, $labels, $blocked, $allowed, $fromEnv): array {
                $rule = $topRules[$row->ip] ?? null;

                return [
                    $i + 1,
                    $row->ip,
                    number_format((int) $row->hits),
                    number_format((int) $row->high),
                    $rule !== null ? ($labels[$rule] ?? strtoupper((string) $rule)) : '—',
                    $row->last_seen ? \Illuminate\Support\Carbon::parse($row->last_seen)->diffForHumans() : '—',
                    isset($allowed[$row->ip]) || isset($fromEnv[$row->ip])
                        ? '<fg=green>whitelisted</>'
                        : (isset($blocked[$row->ip]) ? '<fg=red>blocked</>' : 'not listed'),
                ];
            })->all(),
        );

        $this->line('  <fg=gray>LaraFire logs blocked requests only, so these are the IPs that triggered the firewall most.</>');
        $this->line('  <fg=gray>Block one with: php artisan larafire:ipblock IP</>');
        $this->newLine();

        return self::SUCCESS;
    }
}
