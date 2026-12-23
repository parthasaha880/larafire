<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallLog;
use Larafire\Services\FirewallConfig;
use Larafire\Support\FirewallSchema;

/**
 * The Attack logs page in the terminal.
 *
 *   php artisan larafire:logs                         latest 20 entries
 *   php artisan larafire:logs list --level=high --days=7 --ip=203.0.113.5
 *   php artisan larafire:logs show 123
 *   php artisan larafire:logs status 123 --status=resolved --note="Fixed"
 *   php artisan larafire:logs export --path=storage/app/logs.csv --days=30
 *   php artisan larafire:logs delete 123
 *   php artisan larafire:logs clear --force
 */
class LogsCommand extends Command
{
    use Concerns\RespectsCliMode;

    protected $signature = 'larafire:logs
                            {action=list : list, show, status, export, delete or clear}
                            {id? : The log entry, for show, status and delete}
                            {--ip= : Only this IP}
                            {--level= : Only this level: high, medium, low or monitor}
                            {--rule= : Only this check, e.g. sqli}
                            {--state= : Only incidents with this status: open, investigating, resolved, false_positive}
                            {--search= : Text in the IP, URL or check}
                            {--days= : Only the last N days}
                            {--limit=20 : list: how many entries}
                            {--status= : status: the new status}
                            {--note= : status: a note}
                            {--path= : export: CSV file to write (default storage/app/larafire-logs-<time>.csv)}
                            {--json : list / show: print JSON}
                            {--force : clear: do not ask}';

    protected $description = 'List, inspect, triage, export or clear attack logs from the terminal';

    public function handle(FirewallConfig $config): int
    {
        return match (strtolower((string) $this->argument('action'))) {
            'list' => $this->list($config),
            'show' => $this->show($config),
            'status' => $this->status(),
            'export' => $this->export($config),
            'delete' => $this->delete(),
            'clear' => $this->clear(),
            default => $this->unknown(),
        };
    }

    private function unknown(): int
    {
        $this->components->error('Unknown action. Use list, show, status, export, delete or clear.');

        return self::INVALID;
    }

    /**
     * @return Builder<FirewallLog>
     */
    private function filtered(): Builder
    {
        return FirewallLog::query()
            ->when($this->option('ip'), fn ($q, $ip) => $q->where('ip', $ip))
            ->when($this->option('level'), fn ($q, $level) => $q->where('level', strtolower((string) $level)))
            ->when($this->option('rule'), fn ($q, $rule) => $q->where('middleware', strtolower((string) $rule)))
            ->when($this->option('state') && FirewallSchema::ready(), function ($q): void {
                $state = (string) $this->option('state');
                $state === FirewallLog::STATUS_OPEN
                    ? $q->where(fn ($w) => $w->whereNull('status')->orWhere('status', $state))
                    : $q->where('status', $state);
            })
            ->when($this->option('search'), function ($q, $search): void {
                $like = '%'.$search.'%';
                $q->where(fn ($w) => $w->where('ip', 'like', $like)->orWhere('url', 'like', $like)->orWhere('middleware', 'like', $like));
            })
            ->when($this->option('days'), fn ($q, $days) => $q->where('created_at', '>=', now()->subDays(max(1, (int) $days))->startOfDay()));
    }

    private function list(FirewallConfig $config): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $logs = $this->filtered()->latest('id')->limit($limit)->get();
        $labels = $config->ruleLabels();

        if ($this->option('json')) {
            $this->line((string) json_encode($logs->map(fn (FirewallLog $log) => $this->row($log, $labels))->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        if ($logs->isEmpty()) {
            $this->components->info('No attack logs match.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Time', 'IP', 'Check', 'Level', 'Channel', 'Status', 'URL'], $logs->map(fn (FirewallLog $log) => [
            $log->id,
            $log->created_at?->format('Y-m-d H:i'),
            $log->ip,
            $labels[$log->middleware] ?? $log->middleware,
            $log->level,
            $log->channel,
            FirewallSchema::ready() ? $log->incidentStatus() : '—',
            \Illuminate\Support\Str::limit((string) $log->url, 50),
        ])->all());

        $this->line('  <fg=gray>'.$logs->count().' of '.$this->filtered()->count().' · details: php artisan larafire:logs show <id></>');

        return self::SUCCESS;
    }

    private function show(FirewallConfig $config): int
    {
        if (($log = $this->entry()) === null) {
            return self::FAILURE;
        }

        $row = $this->row($log, $config->ruleLabels()) + [
            'user_agent' => $log->user_agent,
            'response_code' => $log->response_code,
            'rule_id' => $log->rule_id,
            'note' => $log->status_note,
            'finding' => is_array($log->request) ? ($log->request['_detail'] ?? null) : null,
        ];

        if ($this->option('json')) {
            $this->line((string) json_encode($row + ['request' => $log->request], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->components->info('Attack log #'.$log->id);
        foreach ($row as $key => $value) {
            $this->components->twoColumnDetail(in_array($key, ['id', 'ip', 'url'], true) ? strtoupper($key) : ucfirst(str_replace('_', ' ', $key)), $value === null || $value === '' ? '—' : (string) $value);
        }

        return self::SUCCESS;
    }

    private function status(): int
    {
        if (! FirewallSchema::ready()) {
            $this->components->error('Run php artisan migrate first: incident statuses need the newest tables.');

            return self::FAILURE;
        }

        if (($log = $this->entry()) === null) {
            return self::FAILURE;
        }

        $status = strtolower((string) $this->option('status'));

        if (! in_array($status, FirewallLog::STATUSES, true)) {
            $this->components->error('Give --status= one of: '.implode(', ', FirewallLog::STATUSES).'.');

            return self::INVALID;
        }

        $note = $this->option('note');
        $log->forceFill([
            'status' => $status,
            'status_by' => null,
            'status_at' => now(),
            'status_note' => $note !== null ? (string) $note : $log->status_note,
        ])->save();

        FirewallAuditLog::record('incident.status', '1 log entry marked '.$status.' (terminal)', 'log', $log->id, null, ['status' => $status, 'ids' => [$log->id], 'note' => $note]);

        $this->components->info('Log #'.$log->id.' marked '.$status.'.');

        return self::SUCCESS;
    }

    private function export(FirewallConfig $config): int
    {
        $path = (string) ($this->option('path') ?: storage_path('app/larafire-logs-'.now()->format('Ymd-His').'.csv'));
        $dir = dirname($path);

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true)) {
            $this->components->error('Cannot create '.$dir.'.');

            return self::FAILURE;
        }

        $out = @fopen($path, 'w');
        if ($out === false) {
            $this->components->error('Cannot write '.$path.'.');

            return self::FAILURE;
        }

        $labels = $config->ruleLabels();
        $incidents = FirewallSchema::ready();
        $count = 0;

        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel shows non-Latin text
        fputcsv($out, array_merge(['ID', 'Time', 'IP', 'Country', 'Check', 'Level', 'Channel', 'Method', 'URL', 'User agent', 'Finding'], $incidents ? ['Status', 'Note', 'Rule ID'] : []));

        $this->filtered()->latest('id')->limit(50000)->lazyById(1000, 'id')->each(function (FirewallLog $log) use ($out, $labels, $incidents, &$count): void {
            $row = [
                $log->id, $log->created_at?->format('Y-m-d H:i:s'), $log->ip, $log->country_code,
                $labels[$log->middleware] ?? $log->middleware, $log->level, $log->channel, $log->method,
                $log->url, $log->user_agent, is_array($log->request) ? (string) ($log->request['_detail'] ?? '') : '',
            ];
            if ($incidents) {
                array_push($row, $log->incidentStatus(), (string) $log->status_note, $log->rule_id);
            }
            // Cells starting with = + - @ would run as formulas in a spreadsheet.
            fputcsv($out, array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v, $row));
            $count++;
        });

        fclose($out);

        FirewallAuditLog::record('logs.exported', 'Attack logs exported (CSV, terminal)', 'log', null, null, array_filter([
            'ip' => $this->option('ip'), 'level' => $this->option('level'), 'rule' => $this->option('rule'), 'days' => $this->option('days'),
        ]));

        $this->components->info($count.' entries written to '.$path);

        return self::SUCCESS;
    }

    private function delete(): int
    {
        if (($log = $this->entry()) === null) {
            return self::FAILURE;
        }

        $log->delete();
        FirewallAuditLog::record('logs.deleted', 'Log #'.$log->id.' deleted (terminal)', 'log', $log->id);
        $this->components->info('Log #'.$log->id.' deleted.');

        return self::SUCCESS;
    }

    private function clear(): int
    {
        $count = FirewallLog::query()->count();

        if ($count === 0) {
            $this->components->info('There are no attack logs.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Delete all '.$count.' attack logs? This cannot be undone.', false)) {
            $this->components->info('Nothing deleted.');

            return self::SUCCESS;
        }

        FirewallLog::query()->delete();
        FirewallAuditLog::record('logs.cleared', 'All attack logs cleared ('.$count.' entries, terminal)', 'log');
        $this->components->info($count.' attack logs deleted. To delete only old ones, use php artisan larafire:prune --days=N.');

        return self::SUCCESS;
    }

    private function entry(): ?FirewallLog
    {
        $id = $this->argument('id');

        if ($id === null || ! ctype_digit((string) $id)) {
            $this->components->error('Give the log entry ID, e.g. php artisan larafire:logs '.$this->argument('action').' 123');

            return null;
        }

        $log = FirewallLog::query()->find((int) $id);

        if ($log === null) {
            $this->components->error('There is no attack log #'.$id.'.');
        }

        return $log;
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<string, mixed>
     */
    private function row(FirewallLog $log, array $labels): array
    {
        return [
            'id' => $log->id,
            'time' => $log->created_at?->format('Y-m-d H:i:s'),
            'ip' => $log->ip,
            'country' => FirewallLog::hasCountryColumn() ? $log->country_code : null,
            'check' => $labels[$log->middleware] ?? $log->middleware,
            'rule' => $log->middleware,
            'level' => $log->level,
            'channel' => $log->channel,
            'method' => $log->method,
            'url' => $log->url,
            'status' => FirewallSchema::ready() ? $log->incidentStatus() : null,
        ];
    }
}
