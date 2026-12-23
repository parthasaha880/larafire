<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Models\FirewallAuditLog;
use Larafire\Support\FirewallSchema;

class AuditCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:audit
                            {--verify : Check that no entry was changed, added or removed}
                            {--limit=20 : How many recent entries to show}';

    protected $description = 'Show the administrator audit trail, or verify it has not been tampered with';

    public function handle(): int
    {
        if (! FirewallSchema::ready()) {
            $this->error('The audit table does not exist yet: run php artisan migrate.');

            return self::FAILURE;
        }

        if ($this->option('verify')) {
            $result = FirewallAuditLog::verify();

            if ($result['ok']) {
                $this->components->info(sprintf('Audit trail intact: %d entries checked.', $result['checked']));

                return self::SUCCESS;
            }

            $this->components->error(sprintf('Audit trail broken at entry #%d: %s', $result['broken_at'], $result['reason']));
            $this->line('  Entries before it are intact. Look at who had database access around that time.');

            return self::FAILURE;
        }

        $rows = FirewallAuditLog::query()->latest('id')->limit(max(1, (int) $this->option('limit')))->get()
            ->map(fn (FirewallAuditLog $e): array => [
                $e->id,
                $e->created_at?->format('Y-m-d H:i:s'),
                $e->user_name ?? '-',
                $e->action,
                mb_strimwidth($e->summary, 0, 70, '…'),
            ])->all();

        $this->table(['#', 'Time', 'By', 'Action', 'Summary'], $rows);

        return self::SUCCESS;
    }
}
