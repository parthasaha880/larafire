<?php

namespace Larafire\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Larafire\Mail\FirewallReportMail;
use Larafire\Support\FirewallMailer;

class FirewallReportNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(
        public array $report,
        public bool $manual = false,
        public string $format = FirewallReportMail::FORMAT_BOTH,
        public ?string $style = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): FirewallReportMail
    {
        $recipients = $this->mailRecipients($notifiable);

        $mail = new FirewallReportMail($this->report, $this->manual, $this->format, $this->style);

        // The mailer Settings → Email delivery chose.
        app(FirewallMailer::class)->prepare($mail);

        return $mail->to($recipients);
    }

    /**
     * @return list<string>
     */
    private function mailRecipients(object $notifiable): array
    {
        $route = $notifiable instanceof AnonymousNotifiable
            ? $notifiable->routeNotificationFor('mail')
            : $notifiable->routeNotificationFor('mail', $this);

        if (is_string($route) && $route !== '') {
            return [$route];
        }

        if (! is_array($route)) {
            return [];
        }

        $emails = [];

        foreach ($route as $email => $name) {
            if (is_int($email) && is_string($name) && $name !== '') {
                $emails[] = $name;

                continue;
            }

            if (is_string($email) && $email !== '') {
                $emails[] = $email;
            }
        }

        return array_values(array_unique($emails));
    }
}
