<?php

namespace Larafire\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Larafire\Support\FirewallMailer;

/**
 * Alert email for events other than a single attack: IP bans, check failures, lockdown, tests.
 * Queued when the app has a queue; sent at once otherwise.
 */
class SecurityAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string>  $lines
     */
    public function __construct(public string $title, public array $lines = [], public ?string $url = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('[Firewall] '.$this->title)->line($this->title);

        foreach ($this->lines as $label => $value) {
            if ((string) $value !== '') {
                $message->line($label.': '.$value);
            }
        }

        if ($this->url !== null) {
            $message->action('Open LaraFire', $this->url);
        }

        app(FirewallMailer::class)->prepare($message);

        return $message;
    }
}
