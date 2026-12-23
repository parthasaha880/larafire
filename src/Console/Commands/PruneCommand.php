<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Models\FirewallLog;
use Larafire\Services\FirewallConfig;
use Larafire\Support\FirewallSchema;

class PruneCommand extends Command
{
    protected $signature = 'larafire:prune
                            {--days= : Delete attack logs older than this (default: Settings → Log retention)}
                            {--dry-run : Only count what would be deleted}';

    protected $description = 'Delete old attack logs (log retention); incidents under investigation are kept';

    public function handle(FirewallConfig $config): int
    {
        $days = $this->option('days') !== null ? max(0, (int) $this->option('days')) : $config->logRetentionDays();

        if ($days <= 0) {
            $this->line('Log retention is off (logs are kept). Set it in Settings → Log retention or pass --days=90.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days);
        $query = FirewallLog::query()->where('created_at', '<', $cutoff);

        // Incidents someone is investigating are not deleted.
        if (FirewallSchema::ready()) {
            $query->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', FirewallLog::STATUS_INVESTIGATING));
        }

        if ($this->option('dry-run')) {
            $this->info(sprintf('%d log entries older than %s would be deleted.', (clone $query)->count(), $cutoff->toDateString()));

            return self::SUCCESS;
        }

        $deleted = 0;
        // In chunks, so a large table never locks for long.
        do {
            $ids = (clone $query)->orderBy('id')->limit(1000)->pluck('id');
            if ($ids->isEmpty()) {
                break;
            }
            $deleted += FirewallLog::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);

        $this->info(sprintf('Deleted %d log entries older than %d days (before %s).', $deleted, $days, $cutoff->toDateString()));

        // MCP activity has its own retention (FIREWALL_MCP_LOG_DAYS).
        if (($mcp = \Larafire\Mcp\McpMonitor::prune()) > 0) {
            $this->info(sprintf('Deleted %d MCP activity entries.', $mcp));
        }

        return self::SUCCESS;
    }
}
