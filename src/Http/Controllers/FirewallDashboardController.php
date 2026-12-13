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

        return view('firewall::dashboard', [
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
}
