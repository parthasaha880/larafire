<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Larafire\Notifications\FirewallReportNotification;
use Larafire\Services\FirewallReportService;
use Throwable;

class SendFirewallReportCommand extends Command
{
    protected $signature = 'firewall:send-report
                            {--scheduled : Only send when the schedule is due}
                            {--days= : Report period in days}
                            {--format=both : Delivery format: html, pdf, or both}';

    protected $description = 'Send the firewall security report email to configured recipients';

    public function handle(FirewallReportService $reports): int
    {
        if ($this->option('scheduled')) {
            $status = $reports->scheduleDueStatus();

            if (! $status['due']) {
                $message = sprintf(
                    'Firewall report schedule is not due (%s timezone=%s next=%s).',
                    $status['reason'],
                    $status['timezone'],
                    $status['next_at'] ?? 'n/a',
                );
                $this->info($message);
                Log::info($message);

                return self::SUCCESS;
            }
        }

        $recipients = $reports->recipients();

        if ($recipients === []) {
            $this->error('No firewall report recipients configured.');

            return self::FAILURE;
        }

        $days = $this->option('days') !== null
            ? (int) $this->option('days')
            : null;

        $report = $reports->build($days);
        $format = (string) $this->option('format');
        $fromSchedule = (bool) $this->option('scheduled');

        try {
            Notification::route('mail', $recipients)
                ->notifyNow(new FirewallReportNotification(
                    $report,
                    manual: ! $fromSchedule,
                    format: $format,
                ));
        } catch (Throwable $exception) {
            $this->error('Failed to send firewall report: '.$exception->getMessage());
            Log::error('Firewall report email failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $reports->markSent(fromSchedule: $fromSchedule);

        $message = 'Firewall report sent to: '.implode(', ', $recipients)
            .($fromSchedule ? ' (scheduled)' : ' (manual)');
        $this->info($message);
        Log::info($message);

        return self::SUCCESS;
    }
}
