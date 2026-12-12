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
use Larafire\Models\FirewallRule;
use Larafire\Services\FirewallConfig;
use Larafire\Services\LarafireUpdateService;
use Larafire\Support\LarafireVersion;

class FirewallDashboardController extends Controller
{
    public function __invoke(FirewallConfig $config, LarafireUpdateService $updates): View
    {
        $this->authorize('viewAny', FirewallLog::class);

        $ruleLabels = $config->ruleLabels();
        $detectableRules = collect($ruleLabels)
            ->keys()
            ->reject(fn (string $name): bool => $name === 'whitelist')
            ->values();

        $activeRules = $detectableRules
            ->filter(fn (string $name): bool => $config->middlewareEnabled($name))
            ->count();

        $stats = [
            'enabled' => $config->enabled(),
            'logs_today' => FirewallLog::query()->whereDate('created_at', today())->count(),
            'logs_total' => FirewallLog::query()->count(),
            'logs_week' => FirewallLog::query()->where('created_at', '>=', now()->subDays(7))->count(),
            'logs_hour' => FirewallLog::query()->where('created_at', '>=', now()->subHour())->count(),
            'blacklist' => FirewallIp::query()->activeBlacklist()->count(),
            'whitelist' => FirewallIp::query()->whitelist()->count(),
            'active_rules' => $activeRules,
            'detectable_rules' => $detectableRules->count(),
            'high_today' => FirewallLog::query()
                ->whereDate('created_at', today())
                ->where('level', 'high')
                ->count(),
        ];

        $health = $this->buildHealth($config, $stats);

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
            'levelChart' => $levelChart,
            'hourChart' => $hourChart,
            'latestLogId' => (int) ($recentLogs->first()?->id ?? 0),
        ]);
    }

    public function liveAttacks(Request $request, FirewallConfig $config): JsonResponse
    {
        $this->authorize('viewAny', FirewallLog::class);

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
     * @param  array<string, mixed>  $stats
     * @return array{score: int, status: string, label: string, checks: list<array{key: string, label: string, status: string, detail: string}>}
     */
    private function buildHealth(FirewallConfig $config, array $stats): array
    {
        $country = $config->middleware('country');
        $vpn = $config->middleware('vpn');
        $mail = $config->mailNotifications();
        $channels = $config->channels();
        $dbRulesTotal = FirewallRule::query()->count();
        $dbRulesEnabled = FirewallRule::query()->where('is_enabled', true)->count();
        $expiredBlacklist = FirewallIp::query()
            ->blacklist()
            ->whereNotNull('blocked_until')
            ->where('blocked_until', '<=', now())
            ->count();

        $coverage = $stats['detectable_rules'] > 0
            ? (int) round(($stats['active_rules'] / $stats['detectable_rules']) * 100)
            : 0;

        $checks = [
            [
                'key' => 'master',
                'label' => 'Master switch',
                'status' => $stats['enabled'] ? 'ok' : 'critical',
                'detail' => $stats['enabled'] ? 'WAF is enabled' : 'WAF is disabled — all detectors skipped',
            ],
            [
                'key' => 'coverage',
                'label' => 'Detector coverage',
                'status' => $coverage >= 70 ? 'ok' : ($coverage >= 40 ? 'warn' : 'critical'),
                'detail' => "{$stats['active_rules']}/{$stats['detectable_rules']} detectors on ({$coverage}%)",
            ],
            [
                'key' => 'patterns',
                'label' => 'Pattern rules',
                'status' => $dbRulesTotal === 0
                    ? 'warn'
                    : ($dbRulesEnabled > 0 ? 'ok' : 'warn'),
                'detail' => $dbRulesTotal === 0
                    ? 'No DB rules yet — generate defaults'
                    : "{$dbRulesEnabled}/{$dbRulesTotal} pattern rules enabled",
            ],
            [
                'key' => 'country',
                'label' => 'Country restriction',
                'status' => ($country['enabled'] ?? false) && ($country['mode'] ?? 'disabled') !== 'disabled' ? 'ok' : 'warn',
                'detail' => ($country['enabled'] ?? false) && ($country['mode'] ?? 'disabled') !== 'disabled'
                    ? 'Mode: '.ucfirst((string) $country['mode'])
                    : 'Not enforcing geo country filters',
            ],
            [
                'key' => 'vpn',
                'label' => 'VPN / proxy filter',
                'status' => ($vpn['enabled'] ?? false) ? 'ok' : 'warn',
                'detail' => ($vpn['enabled'] ?? false)
                    ? 'Blocking VPN/proxy signals'
                    : 'VPN / proxy filter is off',
            ],
            [
                'key' => 'pressure',
                'label' => 'Live pressure',
                'status' => $stats['logs_hour'] >= 40 ? 'critical' : ($stats['logs_hour'] >= 15 ? 'warn' : 'ok'),
                'detail' => $stats['logs_hour'].' attacks in the last hour',
            ],
            [
                'key' => 'notify',
                'label' => 'Attack alerts',
                'status' => ($mail['enabled'] ?? false) && (($mail['to'] ?? []) !== []) ? 'ok' : 'warn',
                'detail' => ($mail['enabled'] ?? false) && (($mail['to'] ?? []) !== [])
                    ? 'Email notifications enabled'
                    : 'Email alerts are off or have no recipients',
            ],
            [
                'key' => 'hygiene',
                'label' => 'IP list hygiene',
                'status' => $expiredBlacklist > 20 ? 'warn' : 'ok',
                'detail' => $expiredBlacklist > 0
                    ? "{$expiredBlacklist} expired blacklist entries"
                    : 'No expired blacklist entries',
            ],
            [
                'key' => 'channels',
                'label' => 'Channel coverage',
                'status' => ($channels['web'] && $channels['mobile'] && $channels['api'])
                    ? 'ok'
                    : (($channels['web'] || $channels['mobile'] || $channels['api']) ? 'warn' : 'critical'),
                'detail' => collect([
                    $channels['web'] ? 'Web' : null,
                    $channels['mobile'] ? 'Mobile' : null,
                    $channels['api'] ? 'API' : null,
                ])->filter()->implode(', ') ?: 'No channels enabled',
            ],
        ];

        $weights = ['ok' => 1.0, 'warn' => 0.55, 'critical' => 0.0];
        $score = (int) round(
            (array_sum(array_map(
                static fn (array $check): float => $weights[$check['status']] ?? 0.0,
                $checks
            )) / max(1, count($checks))) * 100
        );

        $hasCritical = collect($checks)->contains(fn (array $check): bool => $check['status'] === 'critical');
        $hasWarn = collect($checks)->contains(fn (array $check): bool => $check['status'] === 'warn');

        $status = $hasCritical ? 'critical' : ($hasWarn || $score < 80 ? 'warn' : 'ok');
        $label = match ($status) {
            'critical' => 'Needs attention',
            'warn' => 'Stable with gaps',
            default => 'Healthy',
        };

        return [
            'score' => $score,
            'status' => $status,
            'label' => $label,
            'checks' => $checks,
            'coverage' => $coverage,
        ];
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
}
