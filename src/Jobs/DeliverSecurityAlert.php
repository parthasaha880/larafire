<?php

namespace Larafire\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Larafire\Services\AlertDispatcher;
use Throwable;

/**
 * One alert to one channel (Slack, Teams, Telegram or webhook), sent by a queue worker.
 *
 * The payload holds only the channel name and the message: URLs, tokens and secrets are read
 * from the settings when the job runs, so they never sit in the queue. A failed delivery is
 * retried after 10 s, 1 min and 5 min; a channel turned off in the meantime is skipped.
 */
final class DeliverSecurityAlert implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 4;

    public int $timeout = 30;

    /**
     * @param  array{title: string, lines: array<string, string>, url: ?string, data: array<string, mixed>}  $message
     */
    public function __construct(
        public readonly string $channel,
        public readonly string $event,
        public readonly array $message,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(AlertDispatcher $alerts): void
    {
        $alerts->deliverNow($this->channel, $this->event, $this->message);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('LaraFire alert to '.$this->channel.' failed after retries: '.($e?->getMessage() ?? 'unknown error'));
    }
}
