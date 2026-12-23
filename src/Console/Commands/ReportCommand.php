<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Larafire\Mail\FirewallReportMail;
use Larafire\Notifications\FirewallReportNotification;
use Larafire\Services\FirewallReportService;
use Larafire\Support\FirewallMailer;
use Throwable;

/**
 * The security report in the terminal: email it, save it as HTML or PDF, or choose its style.
 *
 *   php artisan larafire:report send --days=7 --style=executive --to=boss@example.com
 *   php artisan larafire:report pdf --path=storage/app/report.pdf
 *   php artisan larafire:report style incident
 */
class ReportCommand extends Command
{
    use Concerns\RespectsCliMode;

    protected $signature = 'larafire:report
                            {action=send : send, html, pdf or style}
                            {value? : style: the new style (default, executive, incident, technical, pdf)}
                            {--days= : Days the report covers (default: Settings)}
                            {--format= : send: html, pdf or both (default both)}
                            {--style= : send / html / pdf: use this style once instead of the saved one}
                            {--to= : send: these recipients instead of the saved ones (comma-separated)}
                            {--path= : html / pdf: file to write}';

    protected $description = 'Email the security report, save it as HTML or PDF, or choose the email report style';

    public function handle(FirewallReportService $reports): int
    {
        $action = strtolower((string) $this->argument('action'));

        if ($action === 'style') {
            return $this->style($reports);
        }

        if (! in_array($action, ['send', 'html', 'pdf'], true)) {
            $this->components->error('Unknown action. Use send, html, pdf or style.');

            return self::INVALID;
        }

        $style = $this->option('style');
        if ($style !== null && ! in_array($style, FirewallReportService::STYLES, true)) {
            $this->components->error('--style must be one of: '.implode(', ', FirewallReportService::STYLES).'.');

            return self::INVALID;
        }

        $days = $this->option('days') !== null ? max(1, min(90, (int) $this->option('days'))) : null;
        $report = $reports->build($days);

        return $action === 'send'
            ? $this->send($reports, $report, $style)
            : $this->save($reports, $report, $action, $style ?? $reports->reportStyle());
    }

    private function style(FirewallReportService $reports): int
    {
        $options = FirewallReportService::styleOptions();
        $value = $this->argument('value');

        if ($value === null) {
            $current = $reports->reportStyle();
            $this->components->info('Email report style');
            foreach ($options as $key => $option) {
                $this->components->twoColumnDetail(($key === $current ? '<fg=green>* '.$key.'</>' : '  '.$key).' <fg=gray>'.$option['label'].'</>', $option['description']);
            }
            $this->line('  <fg=gray>Change: php artisan larafire:report style <name></>');

            return self::SUCCESS;
        }

        if (! isset($options[$value])) {
            $this->components->error('Unknown style. Use one of: '.implode(', ', array_keys($options)).'.');

            return self::INVALID;
        }

        $before = $reports->reportStyle();
        $reports->saveReportStyle($value);
        \Larafire\Models\FirewallSetting::forgetCache();

        if ($before !== $value) {
            \Larafire\Models\FirewallAuditLog::record('settings.updated', 'Report style changed from the terminal: '.$value, 'settings', null, ['report_style' => $before], ['report_style' => $value]);
        }

        $this->components->info('Report emails now use the '.$options[$value]['label'].' style.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function send(FirewallReportService $reports, array $report, ?string $style): int
    {
        $format = (string) ($this->option('format') ?? FirewallReportMail::FORMAT_BOTH);
        if (! in_array($format, ['html', 'pdf', 'both'], true)) {
            $this->components->error('--format must be html, pdf or both.');

            return self::INVALID;
        }

        $invalid = [];
        $recipients = $this->option('to') !== null
            ? FirewallReportService::parseEmails((string) $this->option('to'), $invalid)
            : $reports->recipients();

        if ($invalid !== []) {
            $this->components->error('Not a valid email address: '.implode(', ', $invalid));

            return self::INVALID;
        }

        if ($recipients === []) {
            $this->components->error('No recipients. Pass --to= or set them: php artisan larafire:settings set notify.to you@example.com');

            return self::FAILURE;
        }

        $mailer = app(FirewallMailer::class);
        if (! $mailer->canSend()) {
            $this->components->error($mailer->describe());

            return self::FAILURE;
        }

        try {
            Notification::route('mail', $recipients)
                ->notifyNow(new FirewallReportNotification($report, manual: true, format: $format, style: $style));
        } catch (Throwable $exception) {
            $this->components->error('The report could not be sent: '.$exception->getMessage());

            return self::FAILURE;
        }

        $reports->markSent();

        $this->components->info('Report ('.($style ?? $reports->reportStyle()).', '.$format.') sent to '.implode(', ', $recipients).' with '.$mailer->describe().'.');

        if ($mailer->onlyLogs()) {
            $this->components->warn('This mailer only writes to the log; nobody receives the email.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function save(FirewallReportService $reports, array $report, string $type, string $style): int
    {
        $path = (string) ($this->option('path') ?: storage_path('app/larafire-report-'.now()->format('Ymd-His').'.'.$type));

        if (! is_dir(dirname($path)) && ! @mkdir(dirname($path), 0755, true)) {
            $this->components->error('Cannot create '.dirname($path).'.');

            return self::FAILURE;
        }

        try {
            $content = $type === 'pdf'
                ? $reports->renderPdf($report, $style)
                : $reports->renderHtml($report, forEmail: true, logoSrc: larafire_logo_png_src(), style: $style === 'pdf' ? 'default' : $style);
        } catch (Throwable $exception) {
            $this->components->error('The report could not be made: '.$exception->getMessage());

            return self::FAILURE;
        }

        if (@file_put_contents($path, $content) === false) {
            $this->components->error('Cannot write '.$path.'.');

            return self::FAILURE;
        }

        $this->components->info(strtoupper($type).' report ('.$style.', '.(int) $report['period_days'].' days) written to '.$path);

        return self::SUCCESS;
    }
}
