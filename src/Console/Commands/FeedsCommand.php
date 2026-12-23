<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Services\ThreatFeeds;

class FeedsCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:feeds
                            {--status : Show the feeds and when they were last updated}
                            {--force : Download even when no rule uses the feeds}
                            {--quiet-when-unused : Exit silently when no rule uses the feeds (the scheduler passes this)}';

    protected $description = 'Download the threat intelligence feeds (malicious IPs, Tor exit nodes, malware domains)';

    /** The scheduler's nightly run (--quiet-when-unused) keeps the feeds fresh in GUI-only mode. */
    protected function allowedWhenCliOff(): bool
    {
        return (bool) $this->option('quiet-when-unused');
    }

    public function handle(ThreatFeeds $feeds): int
    {
        if ($this->option('status')) {
            return $this->showStatus($feeds);
        }

        if (! $feeds->needed() && ! $this->option('force')) {
            if (! $this->option('quiet-when-unused')) {
                $this->warn('No rule uses the feeds: turn on Threat intelligence, Tor blocking or the browser check on the Protection page, or pass --force.');
            }

            return self::SUCCESS;
        }

        $failed = false;

        $feeds->update(function (array $feed, array $status) use (&$failed): void {
            if ($status['error'] !== null) {
                $failed = true;
                $this->error(sprintf('  %-32s failed: %s', $feed['name'], $status['error']));

                return;
            }

            $this->info(sprintf('  %-32s %s entries', $feed['name'], number_format($status['entries'])));
        });

        $this->line('Feeds saved in '.$feeds->directory());

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function showStatus(ThreatFeeds $feeds): int
    {
        $status = $feeds->status();
        $rows = [];

        foreach ($feeds->feeds() as $feed) {
            $state = $status[$feed['key']] ?? null;
            $rows[] = [
                $feed['name'],
                $feed['type'],
                $feed['enabled'] ? 'on' : 'off',
                $state ? number_format((int) $state['entries']) : '-',
                $state['updated_at'] ?? 'never',
                $state['error'] ?? '',
            ];
        }

        $this->table(['Feed', 'Type', 'Enabled', 'Entries', 'Updated', 'Last error'], $rows);
        $this->line($feeds->needed() ? 'A rule uses the feeds.' : 'No rule uses the feeds right now.');

        return self::SUCCESS;
    }
}
