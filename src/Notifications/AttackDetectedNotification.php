<?php

namespace Larafire\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Larafire\Models\FirewallLog;
use Larafire\Support\FirewallMailer;

class AttackDetectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FirewallLog $log) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('[Firewall] Attack detected: '.$this->log->middleware)
            ->line('A firewall rule blocked a request.')
            ->line('IP: '.($this->log->ip ?? 'unknown'))
            ->line('Rule: '.($this->log->middleware ?? 'unknown'))
            ->line('URL: '.($this->log->url ?? 'unknown'))
            ->line('Method: '.($this->log->method ?? 'unknown'))
            ->line('Time: '.$this->log->created_at);

        app(FirewallMailer::class)->prepare($message);

        return $message;
    }
}
