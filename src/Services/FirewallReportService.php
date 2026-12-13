<?php

namespace Larafire\Services;

use Larafire\Support\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;
use Larafire\Models\FirewallSetting;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

final class FirewallReportService
{
    public function __construct(private readonly FirewallConfig $config) {}

    /**
     * @return array{
     *     period_days: int,
     *     from: Carbon,
     *     to: Carbon,
     *     generated_at: Carbon,
     *     totals: array<string, int|bool>,
     *     by_level: array<string, int>,
     *     by_channel: array<string, int>,
     *     by_middleware: list<array{middleware: string, label: string, hits: int}>,
     *     top_ips: list<array{ip: string, hits: int}>,
     *     recent: Collection<int, FirewallLog>,
     *     health: array{score: int, status: string, label: string}
     * }
     */
    public function build(?int $periodDays = null): array
    {
        $periodDays = max(1, min(90, $periodDays ?? $this->reportSettings()['period_days']));
        $to = now();
        $from = now()->subDays($periodDays - 1)->startOfDay();

        $logs = FirewallLog::query()->whereBetween('created_at', [$from, $to]);

        $byLevel = (clone $logs)
            ->selectRaw('level, COUNT(*) as hits')
            ->groupBy('level')
            ->pluck('hits', 'level')
            ->all();

        $byChannel = (clone $logs)
            ->selectRaw("COALESCE(channel, 'unknown') as channel_key, COUNT(*) as hits")
            ->groupBy('channel_key')
            ->pluck('hits', 'channel_key')
            ->all();

        $byMiddleware = (clone $logs)
            ->selectRaw('middleware, COUNT(*) as hits')
            ->whereNotNull('middleware')
            ->groupBy('middleware')
            ->orderByDesc('hits')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'middleware' => (string) $row->middleware,
                'label' => $this->config->ruleLabel((string) $row->middleware),
                'hits' => (int) $row->hits,
            ])
            ->all();

        $topIps = (clone $logs)
            ->selectRaw('ip, COUNT(*) as hits')
            ->whereNotNull('ip')
            ->groupBy('ip')
            ->orderByDesc('hits')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'ip' => (string) $row->ip,
                'hits' => (int) $row->hits,
            ])
            ->all();

        $recent = FirewallLog::query()
            ->whereBetween('created_at', [$from, $to])
            ->latest('id')
            ->limit(15)
            ->get();

        $channels = $this->config->channels();
        $enabledChannels = collect($channels)->filter()->count();
        $attacks = (clone $logs)->count();
        $high = (int) ($byLevel['high'] ?? 0);
        $medium = (int) ($byLevel['medium'] ?? 0);
        $low = (int) ($byLevel['low'] ?? 0);
        $topRule = $byMiddleware[0] ?? null;
        $topIp = $topIps[0] ?? null;
        $highShare = $attacks > 0 ? (int) round(($high / $attacks) * 100) : 0;
        $dominantChannel = collect($byChannel)->sortDesc()->keys()->first();

        $highlights = [];
        $highlights[] = [
            'tone' => $this->config->enabled() ? 'ok' : 'critical',
            'icon' => $this->config->enabled() ? 'ph-shield-check' : 'ph-shield-warning',
            'label' => larafire_t('WAF posture'),
            'value' => $this->config->enabled() ? larafire_t('Protection active') : larafire_t('WAF disabled'),
            'detail' => larafire_t(':count/3 channels covered', ['count' => $enabledChannels]),
        ];
        $highlights[] = [
            'tone' => $highShare >= 40 ? 'critical' : ($highShare >= 20 ? 'warn' : 'ok'),
            'icon' => 'ph-warning-octagon',
            'label' => larafire_t('High-severity share'),
            'value' => $highShare.'%',
            'detail' => larafire_t(':count of :total attacks', ['count' => number_format($high), 'total' => number_format($attacks)]),
        ];
        $highlights[] = [
            'tone' => 'info',
            'icon' => 'ph-crosshair',
            'label' => larafire_t('Top detector'),
            'value' => $topRule['label'] ?? larafire_t('None'),
            'detail' => $topRule
                ? larafire_t(':count hits', ['count' => number_format((int) $topRule['hits'])])
                : larafire_t('No rule activity'),
        ];
        $highlights[] = [
            'tone' => ((int) ($topIp['hits'] ?? 0)) >= 5 ? 'warn' : 'info',
            'icon' => 'ph-globe-hemisphere-west',
            'label' => larafire_t('Noisiest source'),
            'value' => $topIp['ip'] ?? larafire_t('None'),
            'detail' => $topIp
                ? larafire_t(':count hits', ['count' => number_format((int) $topIp['hits'])])
                : larafire_t('No attacking IPs'),
        ];
        if ($dominantChannel) {
            $highlights[] = [
                'tone' => 'info',
                'icon' => 'ph-broadcast',
                'label' => larafire_t('Dominant channel'),
                'value' => strtoupper((string) $dominantChannel),
                'detail' => larafire_t(':count hits', ['count' => number_format((int) ($byChannel[$dominantChannel] ?? 0))]),
            ];
        }

        return [
            'period_days' => $periodDays,
            'from' => $from,
            'to' => $to,
            'generated_at' => now(),
            'totals' => [
                'attacks' => $attacks,
                'high' => $high,
                'medium' => $medium,
                'low' => $low,
                'blacklist' => FirewallIp::query()->activeBlacklist()->count(),
                'whitelist' => FirewallIp::query()->activeWhitelist()->count(),
                'waf_enabled' => $this->config->enabled(),
                'channels_enabled' => $enabledChannels,
                'high_share' => $highShare,
            ],
            'highlights' => $highlights,
            'by_level' => [
                'high' => $high,
                'medium' => $medium,
                'low' => $low,
            ],
            'by_channel' => $byChannel,
            'by_middleware' => $byMiddleware,
            'top_ips' => $topIps,
            'recent' => $recent,
            'health' => [
                'score' => $this->config->enabled() ? (int) round(($enabledChannels / 3) * 100) : 0,
                'status' => $this->config->enabled() ? 'ok' : 'critical',
                'label' => $this->config->enabled() ? larafire_t('Protection active') : larafire_t('WAF disabled'),
            ],
        ];
    }

    /**
     * @return array{
     *     schedule_enabled: bool,
     *     frequency: string,
     *     time: string,
     *     day_of_week: int,
     *     period_days: int,
     *     last_sent_at: string|null,
     *     last_scheduled_slot: string|null
     * }
     */
    public function reportSettings(): array
    {
        $base = [
            'schedule_enabled' => (bool) config('firewall.notifications.report.schedule_enabled', false),
            'frequency' => (string) config('firewall.notifications.report.frequency', 'daily'),
            'time' => (string) config('firewall.notifications.report.time', '09:00'),
            'day_of_week' => (int) config('firewall.notifications.report.day_of_week', 1),
            'period_days' => (int) config('firewall.notifications.report.period_days', 7),
            'last_sent_at' => null,
            'last_scheduled_slot' => null,
        ];

        $override = FirewallSetting::getValue('notifications.report');

        if (! is_array($override)) {
            return $base;
        }

        return [
            'schedule_enabled' => (bool) ($override['schedule_enabled'] ?? $base['schedule_enabled']),
            'frequency' => in_array(($override['frequency'] ?? ''), ['daily', 'weekly'], true)
                ? (string) $override['frequency']
                : $base['frequency'],
            'time' => $this->normalizeTime((string) ($override['time'] ?? '')) ?? $base['time'],
            'day_of_week' => max(0, min(6, (int) ($override['day_of_week'] ?? $base['day_of_week']))),
            'period_days' => max(1, min(90, (int) ($override['period_days'] ?? $base['period_days']))),
            'last_sent_at' => isset($override['last_sent_at']) ? (string) $override['last_sent_at'] : null,
            'last_scheduled_slot' => isset($override['last_scheduled_slot'])
                ? (string) $override['last_scheduled_slot']
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public function saveReportSettings(array $settings): void
    {
        $current = $this->reportSettings();

        // Saving schedule config resets the slot so tonight can fire again after a retest.
        $this->forgetScheduleSlotCaches();

        FirewallSetting::putValue('notifications.report', [
            'schedule_enabled' => (bool) ($settings['schedule_enabled'] ?? false),
            'frequency' => in_array(($settings['frequency'] ?? ''), ['daily', 'weekly'], true)
                ? (string) $settings['frequency']
                : $current['frequency'],
            'time' => $this->normalizeTime((string) ($settings['time'] ?? '')) ?? $current['time'],
            'day_of_week' => max(0, min(6, (int) ($settings['day_of_week'] ?? $current['day_of_week']))),
            'period_days' => max(1, min(90, (int) ($settings['period_days'] ?? $current['period_days']))),
            'last_sent_at' => $current['last_sent_at'],
            'last_scheduled_slot' => null,
        ]);
    }

    public function markSent(bool $fromSchedule = false): void
    {
        $settings = $this->reportSettings();
        $now = now();
        $settings['last_sent_at'] = $now->toIso8601String();

        // Only scheduled sends consume the daily/weekly slot.
        // Manual "Send now" must not block tonight's auto-send.
        if ($fromSchedule) {
            $settings['last_scheduled_slot'] = $this->scheduleSlotKey($settings, $now);
            $this->forgetScheduleSlotCaches();
            Cache::put(
                $this->dueCacheKey(),
                $settings['last_scheduled_slot'],
                $now->copy()->endOfDay()->addDay(),
            );
        }

        FirewallSetting::putValue('notifications.report', $settings);
    }

    public function isScheduleDue(?Carbon $now = null): bool
    {
        return $this->scheduleDueStatus($now)['due'];
    }

    /**
     * @return array{due: bool, reason: string, next_at: string|null, timezone: string}
     */
    public function scheduleDueStatus(?Carbon $now = null): array
    {
        $settings = $this->reportSettings();
        $timezone = (string) config('app.timezone', 'UTC');
        $now ??= now();

        if (! $settings['schedule_enabled']) {
            return [
                'due' => false,
                'reason' => 'Schedule is disabled.',
                'next_at' => null,
                'timezone' => $timezone,
            ];
        }

        [$hour, $minute] = array_map('intval', explode(':', $settings['time']));

        if ($settings['frequency'] === 'weekly' && (int) $now->dayOfWeek !== $settings['day_of_week']) {
            $next = $now->copy()->next($settings['day_of_week'])->setTime($hour, $minute, 0);

            return [
                'due' => false,
                'reason' => larafire_t('Waiting for weekday :day.', ['day' => $next->translatedFormat('l')]),
                'next_at' => $next->toDateTimeString(),
                'timezone' => $timezone,
            ];
        }

        $scheduledAt = $now->copy()->setTime($hour, $minute, 0);
        $slot = $this->scheduleSlotKey($settings, $now);

        if ($now->lt($scheduledAt)) {
            return [
                'due' => false,
                'reason' => 'Waiting for scheduled time.',
                'next_at' => $scheduledAt->toDateTimeString(),
                'timezone' => $timezone,
            ];
        }

        $alreadySent = ($settings['last_scheduled_slot'] ?? null) === $slot
            || Cache::get($this->dueCacheKey()) === $slot
            || Cache::get('firewall.report.sent_date') === $now->toDateString();

        if ($alreadySent) {
            $next = $settings['frequency'] === 'weekly'
                ? $now->copy()->addWeek()->setTime($hour, $minute, 0)
                : $now->copy()->addDay()->setTime($hour, $minute, 0);

            return [
                'due' => false,
                'reason' => 'Already sent for this schedule slot.',
                'next_at' => $next->toDateTimeString(),
                'timezone' => $timezone,
            ];
        }

        return [
            'due' => true,
            'reason' => 'Due now.',
            'next_at' => $scheduledAt->toDateTimeString(),
            'timezone' => $timezone,
        ];
    }

    public function nextScheduledAt(?Carbon $now = null): ?Carbon
    {
        $status = $this->scheduleDueStatus($now);

        return isset($status['next_at']) ? Carbon::parse($status['next_at']) : null;
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return $this->config->mailNotifications()['to'];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function renderHtml(array $report, bool $forEmail = false, bool $forPrint = false, ?string $logoSrc = null): string
    {
        return view('firewall::report.document', [
            'report' => $report,
            'ruleLabels' => $this->config->ruleLabels(),
            'appName' => (string) config('app.name'),
            'forEmail' => $forEmail,
            'forPrint' => $forPrint,
            'logoSrc' => $logoSrc ?? larafire_logo_png_src(),
        ])->render();
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function renderPdf(array $report): string
    {
        $html = $this->renderHtml($report, forEmail: false, forPrint: false);

        $mpdf = new Mpdf([
            'tempDir' => Pdf::getMpdfTempDir(),
            'fontDir' => Pdf::getMpdfFontsDirs(),
            'fontdata' => Pdf::getMpdfFontData(),
            'default_font' => 'dejavusans',
            'format' => 'A4',
            'orientation' => 'P',
            'margin_top' => 12,
            'margin_bottom' => 12,
            'margin_left' => 10,
            'margin_right' => 10,
        ]);

        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function downloadPdf(array $report, ?string $filename = null): Response
    {
        $filename ??= 'firewall-report-'.now()->format('Y-m-d').'.pdf';

        return response($this->renderPdf($report), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private function dueCacheKey(): string
    {
        return 'firewall.report.sent_slot';
    }

    private function forgetScheduleSlotCaches(): void
    {
        Cache::forget($this->dueCacheKey());
        Cache::forget('firewall.report.sent_date');
    }

    /**
     * @param  array{frequency: string, day_of_week: int}  $settings
     */
    private function scheduleSlotKey(array $settings, Carbon $now): string
    {
        if ($settings['frequency'] === 'weekly') {
            return $now->format('o-\WW').'-'.$settings['day_of_week'];
        }

        return $now->toDateString();
    }

    private function normalizeTime(string $time): ?string
    {
        if (preg_match('/^(\d{2}):(\d{2})(?::\d{2})?$/', $time, $matches) !== 1) {
            return null;
        }

        return $matches[1].':'.$matches[2];
    }
}
