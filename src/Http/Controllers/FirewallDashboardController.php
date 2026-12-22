<?php

namespace Larafire\Http\Controllers;

use Larafire\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;
use Larafire\Services\DashboardSummary;
use Larafire\Services\FirewallConfig;
use Larafire\Services\LarafireUpdateService;
use Larafire\Support\Countries;
use Larafire\Support\FirewallAccess;
use Larafire\Support\LarafireVersion;

class FirewallDashboardController extends Controller
{
    public function __invoke(FirewallConfig $config, LarafireUpdateService $updates, DashboardSummary $summary): View
    {
        $this->authorizeDashboard();

        $ruleLabels = $config->ruleLabels();
        $stats = $summary->stats();
        $health = $summary->health($stats);

        $recentLogs = FirewallLog::query()
            ->latest('id')
            ->limit(12)
            ->get();

        $blockedIps = $this->activeBlockedIpSet($recentLogs->pluck('ip')->filter()->all());

        $topIps = FirewallLog::query()
            ->selectRaw('ip, COUNT(*) as hits')
            ->whereNotNull('ip')
            ->groupBy('ip')
            ->orderByDesc('hits')
            ->limit(8)
            ->get();

        $byMiddleware = FirewallLog::query()
            ->selectRaw('middleware, COUNT(*) as hits')
            ->whereNotNull('middleware')
            ->groupBy('middleware')
            ->orderByDesc('hits')
            ->limit(10)
            ->get();

        $countryChart = $this->countryChart();
        $insights = $this->insights();
        [$trafficSummary, $channelStats] = $this->trafficToday($config);

        $byLevel = FirewallLog::query()
            ->selectRaw('level, COUNT(*) as hits')
            ->whereNotNull('level')
            ->groupBy('level')
            ->pluck('hits', 'level');

        $attacksByDay = $this->attacksByDay(14);
        $attacksByHour = $this->attacksByHour();

        $trendChart = [
            'labels' => $attacksByDay->pluck('label')->all(),
            'values' => $attacksByDay->pluck('count')->all(),
        ];

        $ruleChart = $byMiddleware->map(fn ($row): array => [
            'name' => $ruleLabels[$row->middleware] ?? strtoupper((string) $row->middleware),
            'value' => (int) $row->hits,
        ])->values()->all();

        $ipChart = [
            'labels' => $topIps->pluck('ip')->all(),
            'values' => $topIps->map(fn ($row): int => (int) $row->hits)->all(),
        ];

        $levelChart = [
            'labels' => ['High', 'Medium', 'Low'],
            'values' => [
                (int) ($byLevel['high'] ?? 0),
                (int) ($byLevel['medium'] ?? 0),
                (int) ($byLevel['low'] ?? 0),
            ],
        ];

        $hourChart = [
            'labels' => $attacksByHour->pluck('label')->all(),
            'values' => $attacksByHour->pluck('count')->all(),
        ];

        try {
            // Remote check at most once per FIREWALL_UPDATE_INTERVAL (cached; 6s timeout).
            $update = $updates->status();
        } catch (\Throwable) {
            $update = ['available' => false, 'current' => LarafireVersion::current()];
        }

        $engine = \Larafire\Support\FirewallSchema::ready();

        return view('firewall::dashboard', [
            'lockdown' => $config->lockdown(),
            'canLockdown' => FirewallAccess::checkAny(auth()->user(), ['Use Firewall Lockdown', 'Edit Firewall Settings']),
            'performance' => app(\Larafire\Services\PerformanceStats::class)->forDay(),
            'failMode' => $config->failMode(),
            'attacksToday' => FirewallLog::query()->where('created_at', '>=', now()->startOfDay())->where('level', '!=', 'monitor')->count(),
            'openIncidents' => $engine ? FirewallLog::query()->where('level', '!=', 'monitor')->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'open'))->where('created_at', '>=', now()->subDays(7))->count() : null,
            'investigating' => $engine ? FirewallLog::query()->where('status', 'investigating')->count() : null,
            'topRules' => $engine ? \Larafire\Models\FirewallRule::query()->where('hits', '>', 0)->orderByDesc('hits')->limit(6)->get(['id', 'group', 'name', 'action', 'hits', 'last_hit_at']) : collect(),
            'riskyIps' => app(\Larafire\Services\ReputationService::class)->top(8),
            'campaigns' => app(\Larafire\Services\CampaignAnalyzer::class)->recent(24, 3, 5),
            'canBlockCampaigns' => FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'),
            'update' => $update,
            'stats' => $stats,
            'health' => $health,
            'recentLogs' => $recentLogs,
            'blockedIps' => $blockedIps,
            'topIps' => $topIps,
            'byMiddleware' => $byMiddleware,
            'ruleLabels' => $ruleLabels,
            'trendChart' => $trendChart,
            'ruleChart' => $ruleChart,
            'ipChart' => $ipChart,
            'countryChart' => $countryChart,
            'insights' => $insights,
            'trafficSummary' => $trafficSummary,
            'channelStats' => $channelStats,
            'levelChart' => $levelChart,
            'hourChart' => $hourChart,
            'latestLogId' => (int) ($recentLogs->first()?->id ?? 0),
        ]);
    }

    public function liveAttacks(Request $request, FirewallConfig $config): JsonResponse
    {
        $this->authorizeDashboard();

        $afterId = max(0, (int) $request->input('after_id', 0));
        $ruleLabels = $config->ruleLabels();

        if ($afterId > 0) {
            $logs = FirewallLog::query()
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit(40)
                ->get()
                ->sortByDesc('id')
                ->values();
        } else {
            $logs = FirewallLog::query()
                ->latest('id')
                ->limit(12)
                ->get();
        }

        $blockedIps = $this->activeBlockedIpSet($logs->pluck('ip')->filter()->all());

        return response()->json([
            'latest_id' => (int) (FirewallLog::query()->max('id') ?? 0),
            'hour_count' => FirewallLog::query()->where('created_at', '>=', now()->subHour())->count(),
            'attacks' => $logs->map(fn (FirewallLog $log): array => [
                'id' => $log->id,
                'ip' => $log->ip,
                'middleware' => $log->middleware,
                'middleware_label' => $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware),
                'channel' => $log->channel,
                'level' => $log->level,
                'url' => $log->url,
                'created_at' => $log->created_at?->toIso8601String(),
                'created_human' => $log->created_at?->diffForHumans(),
                'is_blocked' => isset($blockedIps[$log->ip]),
            ])->values()->all(),
        ]);
    }

    /**
     * @param  list<string>  $ips
     * @return array<string, true>
     */
    private function activeBlockedIpSet(array $ips): array
    {
        $ips = array_values(array_unique(array_filter($ips)));

        if ($ips === []) {
            return [];
        }

        return array_fill_keys(
            FirewallIp::query()
                ->activeBlacklist()
                ->whereIn('ip', $ips)
                ->pluck('ip')
                ->all(),
            true
        );
    }

    /**
     * @return Collection<int, array{date: string, label: string, count: int}>
     */
    private function attacksByDay(int $days): Collection
    {
        $start = now()->subDays($days - 1)->startOfDay();

        $rows = FirewallLog::query()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as hits')
            ->where('created_at', '>=', $start)
            ->groupBy('day')
            ->pluck('hits', 'day');

        return collect(range(0, $days - 1))->map(function (int $offset) use ($start, $rows): array {
            $date = $start->copy()->addDays($offset);
            $key = $date->toDateString();

            return [
                'date' => $key,
                'label' => $date->format('M j'),
                'count' => (int) ($rows[$key] ?? 0),
            ];
        });
    }

    /**
     * @return Collection<int, array{hour: int, label: string, count: int}>
     */
    private function attacksByHour(): Collection
    {
        $driver = DB::connection()->getDriverName();
        $hourExpression = match ($driver) {
            'sqlite' => "CAST(strftime('%H', created_at) AS INTEGER)",
            'pgsql' => 'EXTRACT(HOUR FROM created_at)::INTEGER',
            default => 'HOUR(created_at)',
        };

        $rows = FirewallLog::query()
            ->selectRaw("{$hourExpression} as hour_bucket, COUNT(*) as hits")
            ->where('created_at', '>=', now()->subDays(7))
            ->groupBy('hour_bucket')
            ->pluck('hits', 'hour_bucket');

        return collect(range(0, 23))->map(function (int $hour) use ($rows): array {
            return [
                'hour' => $hour,
                'label' => Carbon::createFromTime($hour)->format('ga'),
                'count' => (int) ($rows[$hour] ?? $rows[(string) $hour] ?? 0),
            ];
        });
    }

    /**
     * Same rule as the sidebar's Dashboard link: either permission opens the page, so a role
     * given only "View Firewall Dashboard" no longer sees a link that answers 403.
     */
    private function authorizeDashboard(): void
    {
        abort_unless(FirewallAccess::checkAny(auth()->user(), ['View Firewall Dashboard', 'View Firewall Logs']), 403);
    }

    /**
     * Attacks per country: the top 10 for the bar chart, and the top 7 plus "Other countries" for the pie.
     *
     * @return array{bar: array{labels: list<string>, codes: list<string>, values: list<int>}, pie: list<array{name: string, value: int}>}
     */
    private function countryChart(): array
    {
        $empty = ['bar' => ['labels' => [], 'codes' => [], 'values' => []], 'pie' => []];

        if (! FirewallLog::hasCountryColumn()) {
            return $empty;
        }

        $rows = FirewallLog::query()
            ->selectRaw('country_code, COUNT(*) as hits')
            ->whereNotNull('country_code')
            ->groupBy('country_code')
            ->orderByDesc('hits')
            ->get();

        if ($rows->isEmpty()) {
            return $empty;
        }

        $names = Countries::all();
        $label = static fn (string $code): string => $code === 'LO'
            ? larafire_t('Local network')
            : ($names[$code] ?? $code);

        $top = $rows->take(10);
        $pie = $rows->take(7)->map(fn ($row): array => [
            'name' => $label((string) $row->country_code),
            'value' => (int) $row->hits,
        ])->values()->all();

        $rest = (int) $rows->slice(7)->sum('hits');
        if ($rest > 0) {
            $pie[] = ['name' => larafire_t('Other countries'), 'value' => $rest];
        }

        return [
            'bar' => [
                'labels' => $top->map(fn ($row): string => $label((string) $row->country_code))->values()->all(),
                'codes' => $top->pluck('country_code')->map(fn ($c): string => (string) $c)->values()->all(),
                'values' => $top->map(fn ($row): int => (int) $row->hits)->values()->all(),
            ],
            'pie' => $pie,
        ];
    }

    /**
     * The "at a glance" panel: six totals, each over a stated period.
     *
     * @return array<string, int>
     */
    private function insights(): array
    {
        $year = now()->subYear();

        $count = static function (callable $query): int {
            try {
                return (int) $query();
            } catch (\Throwable) {
                return 0; // a table or column a host has not migrated yet
            }
        };

        return [
            'attacks_blocked' => $count(fn () => FirewallLog::query()->count()),
            'high_severity' => $count(fn () => FirewallLog::query()->where('level', 'high')->where('created_at', '>=', $year)->count()),
            'auto_blocked' => $count(fn () => \Larafire\Models\FirewallIpHistory::query()
                ->where('action', 'created')->where('type', 'blacklist')->where('source', 'auto-block')
                ->where('created_at', '>=', $year)->count()),
            // Blocks that ended: removed from the blacklist, or a temporary block that ran out.
            'blocks_released' => $count(fn () => \Larafire\Models\FirewallIpHistory::query()
                ->where('action', 'deleted')->where('type', 'blacklist')->where('created_at', '>=', $year)->count()
                + FirewallIp::query()->where('type', 'blacklist')
                    ->whereNotNull('blocked_until')->whereBetween('blocked_until', [$year, now()])->count()),
            'countries' => $count(fn () => FirewallLog::hasCountryColumn()
                ? FirewallLog::query()->whereNotNull('country_code')->where('country_code', '!=', 'LO')
                    ->where('created_at', '>=', $year)->distinct()->count('country_code')
                : 0),
            'trusted_ips' => $count(fn () => FirewallIp::query()->where('type', 'whitelist')
                ->where(fn ($q) => $q->whereNull('blocked_until')->orWhere('blocked_until', '>', now()))->count()),
        ];
    }

    /**
     * Today: traffic, malicious activity and security actions, plus the same per channel.
     *
     * "Prevents" are blocked attacks; "detects" are events logged without blocking (failed logins).
     *
     * @return array{0: array<string, int|bool>, 1: list<array<string, int|string>>}
     */
    private function trafficToday(FirewallConfig $config): array
    {
        $traffic = app(\Larafire\Services\TrafficStats::class);
        $since = now()->startOfDay();
        $today = $traffic->forDay();

        $summary = [
            'requests' => $today['requests'],
            'sources' => $today['sources'],
            'tracking' => $today['tracking'],
            'assets' => 0,
            'suspected' => 0,
            'prevents' => 0,
            'detects' => 0,
        ];
        $rows = [];

        try {
            $logs = fn () => FirewallLog::query()->where('created_at', '>=', $since);

            $summary['suspected'] = (int) $logs()->whereNotNull('ip')->distinct()->count('ip');
            $summary['detects'] = (int) $logs()->where('middleware', 'login')->count();
            $summary['prevents'] = (int) $logs()->count() - $summary['detects'];

            // Distinct pages attacked (path only: attack payloads make every query string unique).
            $paths = [];
            foreach ($logs()->whereNotNull('url')->distinct()->limit(20000)->pluck('url') as $url) {
                $paths[strtolower(rtrim((string) parse_url((string) $url, PHP_URL_PATH), '/')) ?: '/'] = true;
            }
            $summary['assets'] = count($paths);

            $byChannel = $logs()
                ->selectRaw("channel,
                    SUM(CASE WHEN middleware = 'login' THEN 0 ELSE 1 END) as prevents,
                    SUM(CASE WHEN middleware IN ('bot', 'agent') THEN 1 ELSE 0 END) as bot_prevents,
                    SUM(CASE WHEN level = 'high' THEN 1 ELSE 0 END) as high,
                    SUM(CASE WHEN level = 'medium' THEN 1 ELSE 0 END) as medium,
                    SUM(CASE WHEN level = 'low' THEN 1 ELSE 0 END) as low,
                    SUM(CASE WHEN middleware = 'login' THEN 1 ELSE 0 END) as detects")
                ->groupBy('channel')
                ->get()
                ->keyBy(fn ($row) => strtolower((string) ($row->channel ?? '')));
        } catch (\Throwable) {
            $byChannel = collect();
        }

        $channels = array_values(array_unique(array_merge(
            $config->channelNames(),
            $byChannel->keys()->filter(fn ($k) => $k !== '')->all(),
        )));
        $requests = $traffic->channelRequests($channels);

        foreach ($channels as $channel) {
            $row = $byChannel->get($channel);
            $rows[] = [
                'channel' => $channel,
                'requests' => $requests[$channel] ?? 0,
                'prevents' => (int) ($row->prevents ?? 0),
                'bot_prevents' => (int) ($row->bot_prevents ?? 0),
                'high' => (int) ($row->high ?? 0),
                'medium' => (int) ($row->medium ?? 0),
                'low' => (int) ($row->low ?? 0),
                'detects' => (int) ($row->detects ?? 0),
            ];
        }

        // Logs without a channel (from before channels were recorded).
        if (($row = $byChannel->get('')) !== null) {
            $rows[] = ['channel' => '', 'requests' => 0] + array_map('intval', [
                'prevents' => $row->prevents, 'bot_prevents' => $row->bot_prevents, 'high' => $row->high,
                'medium' => $row->medium, 'low' => $row->low, 'detects' => $row->detects,
            ]);
        }

        // Busiest first.
        usort($rows, fn ($a, $b) => [$b['requests'], $b['prevents']] <=> [$a['requests'], $a['prevents']]);

        return [$summary, $rows];
    }
}
