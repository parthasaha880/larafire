<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Larafire\Notifications\FirewallReportNotification;
use Larafire\Services\FirewallReportService;
use Larafire\Support\FirewallMailer;
use Throwable;

class SendFirewallReportCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'firewall:send-report
                            {--scheduled : Only send when the schedule is due}
                            {--days= : Report period in days}
                            {--format=both : Delivery format for a manual send: html, pdf, or both (schedules use their own)}';

    protected $description = 'Send the firewall security report email to configured recipients';

    /** Scheduled reports (--scheduled, run by the scheduler) are still sent in GUI-only mode. */
    protected function allowedWhenCliOff(): bool
    {
        return (bool) $this->option('scheduled');
    }

    public function handle(FirewallReportService $reports): int
    {
        if ($this->option('scheduled')) {
            return $this->sendDueSchedules($reports);
        }

        $recipients = $reports->recipients();

        if ($recipients === []) {
            $this->error('No firewall report recipients configured.');

            return self::FAILURE;
        }

        $days = $this->option('days') !== null ? (int) $this->option('days') : null;

        if (! $this->deliver($reports, $recipients, $days, (string) $this->option('format'), manual: true)) {
            return self::FAILURE;
        }

        $reports->markSent();
        $this->report('Firewall report sent to: '.implode(', ', $recipients).' (manual)');

        return self::SUCCESS;
    }

    /**
     * Every schedule that is due now gets its report, to its own recipients.
     */
    private function sendDueSchedules(FirewallReportService $reports): int
    {
        $now = now();
        $due = $reports->dueSchedules($now);

        if ($due === []) {
            $status = $reports->scheduleDueStatus($now);
            $this->report(sprintf(
                'Firewall report schedule is not due (%s timezone=%s next=%s).',
                $status['reason'],
                $status['timezone'],
                $status['next_at'] ?? 'n/a',
            ));

            return self::SUCCESS;
        }

        $failed = false;

        foreach ($due as $schedule) {
            $label = $schedule['name'] !== '' ? $schedule['name'] : $schedule['id'];
            $recipients = $reports->scheduleRecipients($schedule);

            if ($recipients === []) {
                $this->error("Firewall report schedule [{$label}] has no recipients.");
                $failed = true;

                continue;
            }

            // Another scheduler run already took this slot.
            if (! $reports->claimSlot($schedule, $now)) {
                continue;
            }

            $days = $this->option('days') !== null ? (int) $this->option('days') : (int) $schedule['period_days'];

            if (! $this->deliver($reports, $recipients, $days, (string) $schedule['format'], manual: false)) {
                $reports->releaseSlot($schedule, $now);
                $failed = true;

                continue;
            }

            $reports->markSent(fromSchedule: true, scheduleId: $schedule['id'], now: $now);
            $this->report("Firewall report [{$label}] sent to: ".implode(', ', $recipients).' (scheduled)');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  list<string>  $recipients
     */
    private function deliver(FirewallReportService $reports, array $recipients, ?int $days, string $format, bool $manual): bool
    {
        $mailer = app(FirewallMailer::class);

        if (! $mailer->canSend()) {
            $this->error('Firewall report not sent: '.$mailer->describe());
            Log::error('Firewall report not sent: '.$mailer->describe());

            return false;
        }

        try {
            Notification::route('mail', $recipients)
                ->notifyNow(new FirewallReportNotification($reports->build($days), manual: $manual, format: $format));
        } catch (Throwable $exception) {
            $this->error('Failed to send firewall report: '.$exception->getMessage());
            Log::error('Firewall report email failed: '.$exception->getMessage());

            return false;
        }

        return true;
    }

    private function report(string $message): void
    {
        $this->info($message);
        Log::info($message);
    }
}
