<?php

namespace Larafire\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Larafire\Models\FirewallLog;
use Larafire\Models\FirewallSetting;
use Larafire\Notifications\AttackDetectedNotification;
use Larafire\Notifications\SecurityAlertNotification;
use Throwable;

/**
 * Security alerts: email (Settings → Email notifications) and chat / webhook channels (Settings →
 * Alert channels): Slack, Microsoft Teams, Telegram and any webhook.
 *
 * Events: attack (at or above the minimum level), ban (an IP banned automatically), failure (a
 * check failed), lockdown (turned on or off). Throttled: the same event, rule and IP alert once per
 * "throttle" minutes, and at most "max per hour" alerts go out; the next one says how many were
 * held back. Delivery (Settings → Alert channels): through the queue (one job per channel, retried
 * with backoff), or after the response; either way the visitor never waits for Slack or the mail
 * server. "auto" queues when the app has a real queue connection, otherwise sends after the response.
 */
final class AlertDispatcher
{
    public const CHANNELS = ['slack', 'teams', 'telegram', 'webhook'];

    public const DELIVERY = ['auto', 'queue', 'after_response'];

    private const LEVELS = ['monitor' => 0, 'low' => 1, 'medium' => 2, 'high' => 3];

    public function __construct(private readonly FirewallConfig $config) {}

    /**
     * Settings with defaults (secrets still encrypted).
     *
     * @return array{min_level: string, throttle_minutes: int, max_per_hour: int, events: array<string, bool>, channels: array<string, array<string, mixed>>}
     */
    public function settings(): array
    {
        $stored = FirewallSetting::getValue('alerts');
        $stored = is_array($stored) ? $stored : [];
        $defaults = (array) config('firewall.alerts', []);
        $level = (string) ($stored['min_level'] ?? $defaults['min_level'] ?? 'low');

        $channels = [];
        foreach (self::CHANNELS as $name) {
            $channels[$name] = array_merge(
                ['enabled' => false, 'url' => '', 'token' => '', 'chat_id' => '', 'secret' => ''],
                (array) ($defaults['channels'][$name] ?? []),
                (array) ($stored['channels'][$name] ?? []),
            );
        }

        return [
            'min_level' => array_key_exists($level, self::LEVELS) && $level !== 'monitor' ? $level : 'low',
            'throttle_minutes' => max(0, (int) ($stored['throttle_minutes'] ?? $defaults['throttle_minutes'] ?? 15)),
            'max_per_hour' => max(1, (int) ($stored['max_per_hour'] ?? $defaults['max_per_hour'] ?? 30)),
            'events' => array_merge(
                ['attack' => true, 'ban' => true, 'failure' => true, 'lockdown' => true],
                array_map('boolval', (array) ($defaults['events'] ?? [])),
                array_map('boolval', (array) ($stored['events'] ?? [])),
            ),
            'channels' => $channels,
            'delivery' => in_array($stored['delivery'] ?? $defaults['delivery'] ?? 'auto', self::DELIVERY, true)
                ? (string) ($stored['delivery'] ?? $defaults['delivery'] ?? 'auto')
                : 'auto',
        ];
    }

    /**
     * How alerts go out now: "queue" or "after_response", with the queue connection and name.
     *
     * @return array{mode: string, chosen: string, connection: string, queue: ?string, driver: string}
     */
    public function delivery(): array
    {
        $chosen = $this->settings()['delivery'];
        $connection = (string) (config('firewall.alerts.queue_connection') ?: config('queue.default', 'sync'));
        $driver = (string) config('queue.connections.'.$connection.'.driver', 'sync');
        $queue = config('firewall.alerts.queue') ?: null;

        $mode = match ($chosen) {
            'queue' => 'queue',
            'after_response' => 'after_response',
            default => $driver !== 'sync' && $driver !== 'null' ? 'queue' : 'after_response',
        };

        return ['mode' => $mode, 'chosen' => $chosen, 'connection' => $connection, 'queue' => $queue, 'driver' => $driver];
    }

    /**
     * Send one message to one channel with the saved settings (used by the queue job).
     *
     * @param  array{title: string, lines: array<string, string>, url: ?string, data: array<string, mixed>}  $message
     */
    public function deliverNow(string $name, string $event, array $message): void
    {
        $channel = $this->settings()['channels'][$name] ?? null;

        if (! is_array($channel) || empty($channel['enabled'])) {
            return; // turned off since the alert was queued
        }

        $this->deliver($name, $channel, $event, $message);
    }

    public function attack(FirewallLog $log): void
    {
        $settings = $this->settings();

        if (! $settings['events']['attack'] || (self::LEVELS[$log->level] ?? 2) < self::LEVELS[$settings['min_level']]) {
            return;
        }

        $rule = $this->config->ruleLabel($log->middleware);
        $country = $log->country_code ? ' ('.$log->country_code.')' : '';

        $this->send('attack', $log->middleware.'|'.$log->ip, [
            'title' => sprintf('%s %s on %s', $rule, $log->level === 'monitor' ? 'seen' : 'blocked', $this->host()),
            'lines' => [
                'IP' => $log->ip.$country,
                'Request' => trim($log->method.' '.$log->url),
                'Level' => (string) $log->level,
                'Finding' => is_array($log->request) ? (string) ($log->request['_detail'] ?? '') : '',
            ],
            'url' => $this->adminUrl('admin.firewall.logs.show', $log->getKey()),
            'data' => [
                'log_id' => $log->getKey(), 'ip' => $log->ip, 'rule' => $log->middleware, 'level' => $log->level,
                'method' => $log->method, 'url' => $log->url, 'country' => $log->country_code, 'channel' => $log->channel,
            ],
        ], fn (array $mail) => Notification::route('mail', $mail)->notify(new AttackDetectedNotification($log)));
    }

    public function ipBanned(string $ip, string $reason, ?\DateTimeInterface $until): void
    {
        if (! $this->settings()['events']['ban']) {
            return;
        }

        $this->send('ban', $ip, [
            'title' => sprintf('IP %s banned on %s', $ip, $this->host()),
            'lines' => ['Reason' => $reason, 'Until' => $until?->format('Y-m-d H:i') ?? 'permanent'],
            'url' => $this->adminUrl('admin.firewall.ips.index', null, ['search' => $ip]),
            'data' => ['ip' => $ip, 'reason' => $reason, 'until' => $until?->format(DATE_ATOM)],
        ]);
    }

    public function checkFailed(string $check, Throwable $e): void
    {
        if (! $this->settings()['events']['failure']) {
            return;
        }

        $mode = 'open';
        try {
            $mode = $this->config->failMode();
        } catch (Throwable) {
            // Settings unreadable: that may be the failure.
        }

        // At most one failure alert per check per hour.
        $this->send('failure', $check, [
            'title' => sprintf('LaraFire check failed on %s', $this->host()),
            'lines' => [
                'Check' => $check,
                'Error' => mb_substr(get_class($e).': '.$e->getMessage(), 0, 300),
                'Fail mode' => $mode === 'closed' ? 'closed: requests are refused (503)' : 'open: requests go through without this check',
            ],
            'url' => $this->adminUrl('admin.firewall.dashboard'),
            'data' => ['check' => $check, 'error' => get_class($e), 'message' => mb_substr($e->getMessage(), 0, 300), 'fail_mode' => $mode],
        ], throttleSeconds: 3600);
    }

    public function lockdownChanged(bool $active, ?string $by, ?string $reason, ?int $until = null): void
    {
        if (! $this->settings()['events']['lockdown']) {
            return;
        }

        $this->send('lockdown', $active ? 'on' : 'off', [
            'title' => sprintf('Emergency lockdown %s on %s', $active ? 'ON' : 'ended', $this->host()),
            'lines' => array_filter([
                'By' => (string) $by,
                'Reason' => (string) $reason,
                'Ends' => $until ? date('Y-m-d H:i', $until) : '',
            ]),
            'url' => $this->adminUrl('admin.firewall.dashboard'),
            'data' => ['active' => $active, 'by' => $by, 'reason' => $reason, 'until' => $until],
        ], throttleSeconds: 0);
    }

    /**
     * Send a test message to every channel that is on, now, and say how each went.
     *
     * @return array<string, string> channel => "ok" or the error
     */
    public function test(): array
    {
        $message = [
            'title' => sprintf('LaraFire test alert from %s', $this->host()),
            'lines' => ['Sent' => now()->format('Y-m-d H:i:s'), 'Note' => 'If you can read this, alerts reach this channel.'],
            'url' => $this->adminUrl('admin.firewall.settings.index'),
            'data' => ['test' => true],
        ];
        $results = [];

        foreach ($this->settings()['channels'] as $name => $channel) {
            if (empty($channel['enabled'])) {
                continue;
            }

            try {
                $this->deliver($name, $channel, 'test', $message);
                $results[$name] = 'ok';
            } catch (Throwable $e) {
                $results[$name] = mb_substr($e->getMessage(), 0, 200);
            }
        }

        $mail = $this->config->mailNotifications();
        if ($mail['enabled'] && $mail['to'] !== []) {
            try {
                Notification::route('mail', $mail['to'])->notifyNow(new SecurityAlertNotification($message['title'], $message['lines'], $message['url']));
                $results['email'] = 'ok';
            } catch (Throwable $e) {
                $results['email'] = mb_substr($e->getMessage(), 0, 200);
            }
        }

        return $results;
    }

    /**
     * Throttle, then send to every channel that is on (after the response).
     *
     * @param  array{title: string, lines: array<string, string>, url: ?string, data: array<string, mixed>}  $message
     * @param  (callable(list<string>): void)|null  $mail  custom email sender
     */
    private function send(string $event, string $subject, array $message, ?callable $mail = null, ?int $throttleSeconds = null): void
    {
        $settings = $this->settings();
        $channels = array_filter($settings['channels'], static fn (array $c): bool => ! empty($c['enabled']));
        $mailSettings = $this->config->mailNotifications();
        $mailTo = $mailSettings['enabled'] ? array_values(array_filter((array) $mailSettings['to'])) : [];

        if ($channels === [] && $mailTo === []) {
            return;
        }

        $throttle = $throttleSeconds ?? $settings['throttle_minutes'] * 60;

        try {
            if ($throttle > 0 && ! Cache::add('larafire.alert.'.$event.'.'.sha1($subject), true, $throttle)) {
                return; // the same alert went out a moment ago
            }

            $hour = 'larafire.alert.hour.'.date('YmdH');
            Cache::add($hour, 0, 3600);
            if ((int) Cache::increment($hour) > $settings['max_per_hour']) {
                Cache::add('larafire.alert.held', 0, 7200);
                Cache::increment('larafire.alert.held');

                return;
            }

            $held = (int) Cache::pull('larafire.alert.held', 0);
            if ($held > 0) {
                $message['lines']['Held back'] = $held.' alert(s) in the last hour (limit '.$settings['max_per_hour'].'/hour)';
            }
        } catch (Throwable) {
            // No cache: send without throttling rather than not at all.
        }

        if ($this->delivery()['mode'] === 'queue' && $this->queue(array_keys($channels), $event, $message)) {
            // Mail notifications queue themselves (ShouldQueue).
            if ($mailTo !== []) {
                try {
                    $mail !== null
                        ? $mail($mailTo)
                        : Notification::route('mail', $mailTo)->notify(new SecurityAlertNotification($message['title'], $message['lines'], $message['url']));
                } catch (Throwable $e) {
                    Log::warning('LaraFire alert email failed: '.$e->getMessage());
                }
            }

            return;
        }

        $this->later(function () use ($channels, $event, $message, $mailTo, $mail): void {
            foreach ($channels as $name => $channel) {
                try {
                    $this->deliver($name, $channel, $event, $message);
                } catch (Throwable $e) {
                    Log::warning('LaraFire alert to '.$name.' failed: '.$e->getMessage());
                }
            }

            if ($mailTo !== []) {
                try {
                    $mail !== null
                        ? $mail($mailTo)
                        : Notification::route('mail', $mailTo)->notify(new SecurityAlertNotification($message['title'], $message['lines'], $message['url']));
                } catch (Throwable $e) {
                    Log::warning('LaraFire alert email failed: '.$e->getMessage());
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $channel
     * @param  array{title: string, lines: array<string, string>, url: ?string, data: array<string, mixed>}  $message
     */
    private function deliver(string $name, array $channel, string $event, array $message): void
    {
        $lines = array_filter($message['lines'], static fn ($v): bool => (string) $v !== '');
        $text = $message['title']."\n".implode("\n", array_map(static fn ($k, $v): string => $k.': '.$v, array_keys($lines), $lines))
            .($message['url'] ? "\n".$message['url'] : '');

        $response = match ($name) {
            'slack' => Http::timeout(5)->post($this->url($channel['url']), [
                'text' => $text,
                'blocks' => [
                    ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => '*'.$message['title'].'*']],
                    ['type' => 'section', 'fields' => array_values(array_map(static fn ($k, $v): array => ['type' => 'mrkdwn', 'text' => '*'.$k.'*'."\n".mb_substr((string) $v, 0, 900)], array_keys($lines), $lines))],
                    ...($message['url'] ? [['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '<'.$message['url'].'|Open in LaraFire>']]]] : []),
                ],
            ]),
            // Teams: classic incoming webhooks read "text"; Workflows webhooks read the Adaptive Card.
            'teams' => Http::timeout(5)->post($this->url($channel['url']), [
                'type' => 'message',
                'text' => $text,
                'attachments' => [[
                    'contentType' => 'application/vnd.microsoft.card.adaptive',
                    'content' => [
                        '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
                        'type' => 'AdaptiveCard',
                        'version' => '1.4',
                        'body' => [
                            ['type' => 'TextBlock', 'text' => $message['title'], 'weight' => 'Bolder', 'wrap' => true],
                            ['type' => 'FactSet', 'facts' => array_values(array_map(static fn ($k, $v): array => ['title' => $k, 'value' => (string) $v], array_keys($lines), $lines))],
                        ],
                        'actions' => $message['url'] ? [['type' => 'Action.OpenUrl', 'title' => 'Open in LaraFire', 'url' => $message['url']]] : [],
                    ],
                ]],
            ]),
            'telegram' => Http::timeout(5)->asForm()->post('https://api.telegram.org/bot'.$this->secret((string) $channel['token']).'/sendMessage', [
                'chat_id' => (string) $channel['chat_id'],
                'text' => mb_substr($text, 0, 4000),
                'disable_web_page_preview' => 'true',
            ]),
            'webhook' => $this->webhook($channel, $event, $message),
            default => null,
        };

        if ($response !== null && ! $response->successful()) {
            throw new \RuntimeException('HTTP '.$response->status().': '.mb_substr((string) $response->body(), 0, 150));
        }
    }

    /**
     * Any URL: JSON with the event and its data, signed with HMAC-SHA256 when a secret is set
     * (header X-Larafire-Signature: sha256=<hex of the body>).
     *
     * @param  array<string, mixed>  $channel
     * @param  array{title: string, lines: array<string, string>, url: ?string, data: array<string, mixed>}  $message
     */
    private function webhook(array $channel, string $event, array $message): \Illuminate\Http\Client\Response
    {
        $body = (string) json_encode([
            'event' => $event,
            'title' => $message['title'],
            'data' => $message['data'],
            'details' => $message['lines'],
            'url' => $message['url'],
            'site' => $this->host(),
            'sent_at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $headers = ['X-Larafire-Event' => $event, 'User-Agent' => 'LaraFire-Alerts'];
        $secret = $this->secret((string) ($channel['secret'] ?? ''));

        if ($secret !== '') {
            $headers['X-Larafire-Signature'] = 'sha256='.hash_hmac('sha256', $body, $secret);
        }

        return Http::timeout(5)->withHeaders($headers)->withBody($body, 'application/json')->post($this->url($channel['url']));
    }

    /** Only http(s) URLs; a webhook URL is a secret and stored encrypted. */
    private function url(mixed $value): string
    {
        $url = $this->secret((string) $value);

        if (! preg_match('~^https?://~i', $url)) {
            throw new \InvalidArgumentException('No valid URL set.');
        }

        return $url;
    }

    /** Settings keep secrets encrypted ("enc:…"); config values are plain. */
    public function secret(string $value): string
    {
        if (! str_starts_with($value, 'enc:')) {
            return $value;
        }

        try {
            return Crypt::decryptString(substr($value, 4));
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * One job per channel. False when the queue cannot be reached: the caller then sends after
     * the response instead, so the alert is not lost.
     *
     * @param  list<string>  $channels
     * @param  array{title: string, lines: array<string, string>, url: ?string, data: array<string, mixed>}  $message
     */
    private function queue(array $channels, string $event, array $message): bool
    {
        $delivery = $this->delivery();

        try {
            foreach ($channels as $name) {
                $job = new \Larafire\Jobs\DeliverSecurityAlert($name, $event, $message);
                $job->onConnection($delivery['connection']);

                if ($delivery['queue'] !== null) {
                    $job->onQueue($delivery['queue']);
                }

                app(\Illuminate\Contracts\Bus\Dispatcher::class)->dispatch($job); // now, inside the try
            }

            return true;
        } catch (Throwable $e) {
            Log::warning('LaraFire could not queue an alert, sending it after the response: '.$e->getMessage());

            return false;
        }
    }

    private function later(\Closure $callback): void
    {
        // Web requests: after the response is sent. Console and queue: right away.
        if (! app()->runningInConsole() && method_exists(app(), 'terminating')) {
            app()->terminating(static function () use ($callback): void {
                try {
                    $callback();
                } catch (Throwable) {
                    // Never surface alert errors.
                }
            });

            return;
        }

        $callback();
    }

    private function host(): string
    {
        try {
            return (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: config('app.name', 'Laravel'));
        } catch (Throwable) {
            return 'Laravel';
        }
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function adminUrl(string $route, mixed $parameter = null, array $query = []): ?string
    {
        try {
            return \Illuminate\Support\Facades\Route::has($route)
                ? route($route, array_filter([$parameter, ...$query], static fn ($v): bool => $v !== null))
                : null;
        } catch (Throwable) {
            return null;
        }
    }
}
