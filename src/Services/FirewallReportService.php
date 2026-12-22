<?php

namespace Larafire\Services;

use Larafire\Support\Pdf;
use Carbon\Carbon;
use Carbon\CarbonInterface;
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

    public const MAX_SCHEDULES = 20;

    /**
     * Report settings: the master switch, the list of schedules, and when a report was last sent.
     * frequency/time/day_of_week/period_days mirror the first schedule, for callers that read them.
     *
     * @return array{
     *     schedule_enabled: bool,
     *     frequency: string,
     *     time: string,
     *     day_of_week: int,
     *     period_days: int,
     *     last_sent_at: string|null,
     *     last_scheduled_slot: string|null,
     *     schedules: list<array<string, mixed>>
     * }
     */
    public function reportSettings(): array
    {
        $base = [
            'frequency' => (string) config('firewall.notifications.report.frequency', 'daily'),
            'time' => (string) config('firewall.notifications.report.time', '09:00'),
            'day_of_week' => (int) config('firewall.notifications.report.day_of_week', 1),
            'period_days' => (int) config('firewall.notifications.report.period_days', 7),
        ];

        $stored = FirewallSetting::getValue('notifications.report');
        $stored = is_array($stored) ? $stored : [];

        if (isset($stored['schedules']) && is_array($stored['schedules'])) {
            $schedules = [];
            foreach (array_values($stored['schedules']) as $i => $schedule) {
                if (is_array($schedule)) {
                    $schedules[] = $this->normalizeSchedule($schedule, $base, $i);
                }
            }
        } else {
            // Settings saved before multiple schedules: the one schedule becomes the first entry.
            $schedules = [$this->normalizeSchedule([
                'id' => 'default',
                'frequency' => $stored['frequency'] ?? null,
                'time' => $stored['time'] ?? null,
                'day_of_week' => $stored['day_of_week'] ?? null,
                'period_days' => $stored['period_days'] ?? null,
                'last_scheduled_slot' => $stored['last_scheduled_slot'] ?? null,
            ], $base, 0)];
        }

        $first = $schedules[0] ?? $this->normalizeSchedule([], $base, 0);

        return [
            'schedule_enabled' => (bool) ($stored['schedule_enabled'] ?? config('firewall.notifications.report.schedule_enabled', false)),
            'frequency' => $first['frequency'],
            'time' => $first['time'],
            'day_of_week' => $first['day_of_week'],
            'period_days' => $first['period_days'],
            'last_sent_at' => isset($stored['last_sent_at']) ? (string) $stored['last_sent_at'] : null,
            'last_scheduled_slot' => $first['last_scheduled_slot'],
            'schedules' => $schedules,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function schedules(): array
    {
        return $this->reportSettings()['schedules'];
    }

    /**
     * @param  array<string, mixed>  $settings  schedule_enabled, and schedules (list) — or the single-schedule
     *                                          keys frequency/time/day_of_week/period_days of older callers.
     */
    public function saveReportSettings(array $settings): void
    {
        $current = $this->reportSettings();
        $base = ['frequency' => 'daily', 'time' => '09:00', 'day_of_week' => 1, 'period_days' => 7];

        $incoming = $settings['schedules'] ?? [[
            'id' => $current['schedules'][0]['id'] ?? 'default',
            'frequency' => $settings['frequency'] ?? null,
            'time' => $settings['time'] ?? null,
            'day_of_week' => $settings['day_of_week'] ?? null,
            'period_days' => $settings['period_days'] ?? null,
            'recipients' => $current['schedules'][0]['recipients'] ?? [],
        ]];

        $previous = collect($current['schedules'])->keyBy('id');
        $schedules = [];

        foreach (array_slice(array_values((array) $incoming), 0, self::MAX_SCHEDULES) as $i => $schedule) {
            if (! is_array($schedule)) {
                continue;
            }

            $schedule = $this->normalizeSchedule($schedule, $base, $i);
            $old = $previous->get($schedule['id']);

            // A schedule whose timing did not change keeps its slot, so saving never re-sends today's report.
            $sameTiming = $old && $old['frequency'] === $schedule['frequency'] && $old['time'] === $schedule['time']
                && $old['day_of_week'] === $schedule['day_of_week'];
            $schedule['last_scheduled_slot'] = $sameTiming ? $old['last_scheduled_slot'] : null;
            $schedule['last_sent_at'] = $old['last_sent_at'] ?? null;

            $schedules[] = $schedule;
        }

        FirewallSetting::putValue('notifications.report', [
            'schedule_enabled' => (bool) ($settings['schedule_enabled'] ?? false),
            'last_sent_at' => $current['last_sent_at'],
            'schedules' => $schedules,
        ]);
    }

    /**
     * Record a send. A scheduled send (with its schedule id) uses up that schedule's current slot;
     * a manual "Send now" only updates "last sent" and never blocks a scheduled one.
     */
    public function markSent(bool $fromSchedule = false, ?string $scheduleId = null, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $stored = FirewallSetting::getValue('notifications.report');
        $settings = $this->reportSettings();

        $data = [
            'schedule_enabled' => $settings['schedule_enabled'],
            'last_sent_at' => $now->toIso8601String(),
            'schedules' => $settings['schedules'],
        ];

        if ($fromSchedule) {
            foreach ($data['schedules'] as &$schedule) {
                if ($scheduleId === null || $schedule['id'] === $scheduleId) {
                    $schedule['last_scheduled_slot'] = $this->scheduleSlotKey($schedule, $now);
                    $schedule['last_sent_at'] = $now->toIso8601String();
                }
            }
            unset($schedule);
        }

        // Keep the stored master switch even when it came from config.
        if (is_array($stored) && array_key_exists('schedule_enabled', $stored)) {
            $data['schedule_enabled'] = (bool) $stored['schedule_enabled'];
        }

        FirewallSetting::putValue('notifications.report', $data);
    }

    public function isScheduleDue(?CarbonInterface $now = null): bool
    {
        return $this->scheduleDueStatus($now)['due'];
    }

    /**
     * Schedules due right now (enabled, past their time today, not sent for this slot yet).
     *
     * @return list<array<string, mixed>>
     */
    public function dueSchedules(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $settings = $this->reportSettings();

        if (! $settings['schedule_enabled']) {
            return [];
        }

        return array_values(array_filter(
            $settings['schedules'],
            fn (array $schedule): bool => $this->scheduleStatus($schedule, $now)['due'],
        ));
    }

    /**
     * Take a schedule's current slot so overlapping scheduler runs send it once.
     */
    public function claimSlot(array $schedule, ?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return Cache::add(
            'firewall.report.slot.'.$schedule['id'].'.'.$this->scheduleSlotKey($schedule, $now),
            true,
            $now->copy()->addDays(8),
        );
    }

    /**
     * Give a slot back after a failed send, so the next scheduler run retries it.
     */
    public function releaseSlot(array $schedule, ?CarbonInterface $now = null): void
    {
        Cache::forget('firewall.report.slot.'.$schedule['id'].'.'.$this->scheduleSlotKey($schedule, $now ?? now()));
    }

    /**
     * Overall status: due when any schedule is due; otherwise the soonest next send.
     *
     * @return array{due: bool, reason: string, next_at: string|null, timezone: string}
     */
    public function scheduleDueStatus(?CarbonInterface $now = null): array
    {
        $settings = $this->reportSettings();
        $timezone = (string) config('app.timezone', 'UTC');
        $now ??= now();

        if (! $settings['schedule_enabled']) {
            return ['due' => false, 'reason' => 'Schedule is disabled.', 'next_at' => null, 'timezone' => $timezone];
        }

        $statuses = array_map(fn (array $s): array => $this->scheduleStatus($s, $now), $settings['schedules']);
        $due = array_values(array_filter($statuses, fn (array $s): bool => $s['due']));

        if ($due !== []) {
            return $due[0] + ['timezone' => $timezone];
        }

        $upcoming = array_values(array_filter($statuses, fn (array $s): bool => $s['next_at'] !== null));
        usort($upcoming, fn (array $a, array $b): int => strcmp((string) $a['next_at'], (string) $b['next_at']));

        return ($upcoming[0] ?? ['due' => false, 'reason' => 'No schedule is enabled.', 'next_at' => null])
            + ['timezone' => $timezone];
    }

    /**
     * @param  array<string, mixed>  $schedule
     * @return array{due: bool, reason: string, next_at: string|null}
     */
    public function scheduleStatus(array $schedule, ?CarbonInterface $now = null): array
    {
        $now ??= now();

        if (! ($schedule['enabled'] ?? true)) {
            return ['due' => false, 'reason' => 'Schedule is paused.', 'next_at' => null];
        }

        [$hour, $minute] = array_map('intval', explode(':', (string) $schedule['time']));

        if ($schedule['frequency'] === 'weekly' && (int) $now->dayOfWeek !== (int) $schedule['day_of_week']) {
            $next = $now->copy()->next((int) $schedule['day_of_week'])->setTime($hour, $minute, 0);

            return [
                'due' => false,
                'reason' => larafire_t('Waiting for weekday :day.', ['day' => $next->translatedFormat('l')]),
                'next_at' => $next->toDateTimeString(),
            ];
        }

        $scheduledAt = $now->copy()->setTime($hour, $minute, 0);

        if ($now->lt($scheduledAt)) {
            return ['due' => false, 'reason' => 'Waiting for scheduled time.', 'next_at' => $scheduledAt->toDateTimeString()];
        }

        if (($schedule['last_scheduled_slot'] ?? null) === $this->scheduleSlotKey($schedule, $now)) {
            $next = $schedule['frequency'] === 'weekly'
                ? $scheduledAt->copy()->addWeek()
                : $scheduledAt->copy()->addDay();

            return ['due' => false, 'reason' => 'Already sent for this schedule slot.', 'next_at' => $next->toDateTimeString()];
        }

        return ['due' => true, 'reason' => 'Due now.', 'next_at' => $scheduledAt->toDateTimeString()];
    }

    public function nextScheduledAt(?CarbonInterface $now = null): ?Carbon
    {
        $status = $this->scheduleDueStatus($now);

        return isset($status['next_at']) ? Carbon::parse($status['next_at']) : null;
    }

    /**
     * Recipients of a schedule: its own list, or the notification recipients when it has none.
     *
     * @param  array<string, mixed>  $schedule
     * @return list<string>
     */
    public function scheduleRecipients(array $schedule): array
    {
        $own = array_values(array_filter((array) ($schedule['recipients'] ?? [])));

        return $own !== [] ? $own : $this->recipients();
    }

    /**
     * "a@x.com, b@y.org; c@z.net" → valid, unique addresses. Invalid ones go to $invalid.
     *
     * @param  list<string>  $invalid
     * @return list<string>
     */
    public static function parseEmails(string $raw, array &$invalid = []): array
    {
        $emails = [];

        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $email) {
            $email = trim($email);

            if ($email === '') {
                continue;
            }

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $invalid[] = $email;

                continue;
            }

            $emails[strtolower($email)] = $email;
        }

        return array_values($emails);
    }

    /**
     * @param  array<string, mixed>  $schedule
     * @param  array{frequency: string, time: string, day_of_week: int, period_days: int}  $base
     * @return array<string, mixed>
     */
    private function normalizeSchedule(array $schedule, array $base, int $index): array
    {
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($schedule['id'] ?? '')) ?: 's'.substr(md5(uniqid((string) $index, true)), 0, 8);
        $recipients = $schedule['recipients'] ?? [];
        $recipients = is_array($recipients) ? $recipients : self::parseEmails((string) $recipients);
        $format = (string) ($schedule['format'] ?? 'both');

        return [
            'id' => substr($id, 0, 40),
            'name' => mb_substr(trim((string) ($schedule['name'] ?? '')), 0, 60),
            'enabled' => (bool) ($schedule['enabled'] ?? true),
            'frequency' => in_array($schedule['frequency'] ?? null, ['daily', 'weekly'], true) ? $schedule['frequency'] : $base['frequency'],
            'time' => $this->normalizeTime((string) ($schedule['time'] ?? '')) ?? $base['time'],
            'day_of_week' => max(0, min(6, (int) ($schedule['day_of_week'] ?? $base['day_of_week']))),
            'period_days' => max(1, min(90, (int) ($schedule['period_days'] ?? $base['period_days']))),
            'format' => in_array($format, ['html', 'pdf', 'both'], true) ? $format : 'both',
            'recipients' => array_values(array_filter(array_map('strval', $recipients))),
            'last_scheduled_slot' => isset($schedule['last_scheduled_slot']) ? (string) $schedule['last_scheduled_slot'] : null,
            'last_sent_at' => isset($schedule['last_sent_at']) ? (string) $schedule['last_sent_at'] : null,
        ];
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

    /**
     * @param  array{frequency: string, day_of_week: int}  $settings
     */
    private function scheduleSlotKey(array $settings, CarbonInterface $now): string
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
