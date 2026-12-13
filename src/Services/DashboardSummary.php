<?php

namespace Larafire\Services;

use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;
use Larafire\Models\FirewallRule;

/**
 * The dashboard's headline numbers and "Firewall Health" checks, shared by the web dashboard
 * and `php artisan larafire:dashboard` so both always show the same figures.
 */
final class DashboardSummary
{
    public function __construct(private readonly FirewallConfig $config) {}

    /**
     * @return array{enabled: bool, logs_today: int, logs_total: int, logs_week: int, logs_hour: int, blacklist: int, whitelist: int, active_rules: int, detectable_rules: int, high_today: int}
     */
    public function stats(): array
    {
        $detectableRules = collect($this->config->ruleLabels())
            ->keys()
            ->reject(fn (string $name): bool => $name === 'whitelist')
            ->values();

        $activeRules = $detectableRules
            ->filter(fn (string $name): bool => $this->config->middlewareEnabled($name))
            ->count();

        return [
            'enabled' => $this->config->enabled(),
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
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return array{score: int, status: string, label: string, checks: list<array{key: string, label: string, status: string, detail: string}>}
     */
    public function health(array $stats): array
    {
        $country = $this->config->middleware('country');
        $vpn = $this->config->middleware('vpn');
        $mail = $this->config->mailNotifications();
        $channels = $this->config->channels();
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
}
