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
            'whitelist' => FirewallIp::query()->activeWhitelist()->count(),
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
                'label' => larafire_t('Master switch'),
                'status' => $stats['enabled'] ? 'ok' : 'critical',
                'detail' => $stats['enabled'] ? larafire_t('WAF is enabled') : larafire_t('WAF is disabled — all detectors skipped'),
            ],
            [
                'key' => 'coverage',
                'label' => larafire_t('Detector coverage'),
                'status' => $coverage >= 70 ? 'ok' : ($coverage >= 40 ? 'warn' : 'critical'),
                'detail' => larafire_t(':active/:total detectors on (:percent%)', ['active' => $stats['active_rules'], 'total' => $stats['detectable_rules'], 'percent' => $coverage]),
            ],
            [
                'key' => 'patterns',
                'label' => larafire_t('Pattern rules'),
                'status' => $dbRulesTotal === 0
                    ? 'warn'
                    : ($dbRulesEnabled > 0 ? 'ok' : 'warn'),
                'detail' => $dbRulesTotal === 0
                    ? larafire_t('No DB rules yet — generate defaults')
                    : larafire_t(':enabled/:total pattern rules enabled', ['enabled' => $dbRulesEnabled, 'total' => $dbRulesTotal]),
            ],
            [
                'key' => 'country',
                'label' => larafire_t('Country restriction'),
                'status' => ($country['enabled'] ?? false) && ($country['mode'] ?? 'disabled') !== 'disabled' ? 'ok' : 'warn',
                'detail' => ($country['enabled'] ?? false) && ($country['mode'] ?? 'disabled') !== 'disabled'
                    ? larafire_t('Mode: :mode', ['mode' => larafire_t(ucfirst((string) $country['mode']))])
                    : larafire_t('Not enforcing geo country filters'),
            ],
            [
                'key' => 'vpn',
                'label' => larafire_t('VPN / proxy filter'),
                'status' => ($vpn['enabled'] ?? false) ? 'ok' : 'warn',
                'detail' => ($vpn['enabled'] ?? false)
                    ? larafire_t('Blocking VPN/proxy signals')
                    : larafire_t('VPN / proxy filter is off'),
            ],
            [
                'key' => 'pressure',
                'label' => larafire_t('Live pressure'),
                'status' => $stats['logs_hour'] >= 40 ? 'critical' : ($stats['logs_hour'] >= 15 ? 'warn' : 'ok'),
                'detail' => larafire_t(':count attacks in the last hour', ['count' => $stats['logs_hour']]),
            ],
            [
                'key' => 'notify',
                'label' => larafire_t('Attack alerts'),
                'status' => ($mail['enabled'] ?? false) && (($mail['to'] ?? []) !== []) ? 'ok' : 'warn',
                'detail' => ($mail['enabled'] ?? false) && (($mail['to'] ?? []) !== [])
                    ? larafire_t('Email notifications enabled')
                    : larafire_t('Email alerts are off or have no recipients'),
            ],
            [
                'key' => 'hygiene',
                'label' => larafire_t('IP list hygiene'),
                'status' => $expiredBlacklist > 20 ? 'warn' : 'ok',
                'detail' => $expiredBlacklist > 0
                    ? larafire_t(':count expired blacklist entries', ['count' => $expiredBlacklist])
                    : larafire_t('No expired blacklist entries'),
            ],
            [
                'key' => 'channels',
                'label' => larafire_t('Channel coverage'),
                'status' => ($channels['web'] && $channels['mobile'] && $channels['api'])
                    ? 'ok'
                    : (($channels['web'] || $channels['mobile'] || $channels['api']) ? 'warn' : 'critical'),
                'detail' => collect([
                    $channels['web'] ? larafire_t('Web') : null,
                    $channels['mobile'] ? larafire_t('Mobile') : null,
                    $channels['api'] ? larafire_t('API') : null,
                ])->filter()->implode(', ') ?: larafire_t('No channels enabled'),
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
            'critical' => larafire_t('Needs attention'),
            'warn' => larafire_t('Stable with gaps'),
            default => larafire_t('Healthy'),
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
