<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Services\LarafireUpdateService;
use Throwable;

class UpdateCommand extends Command
{
    protected $signature = 'larafire:update
                            {--check : Only check whether a new version is available}
                            {--force : Do not ask for confirmation}
                            {--rollback : Restore the previous version and settings after a failed update}';

    protected $description = 'Check for and install LaraFire updates (settings are backed up and restored on failure)';

    public function handle(LarafireUpdateService $updates): int
    {
        try {
            if ($this->option('rollback')) {
                $updates->rollback();
                $this->report($updates->progress());

                return ($updates->progress()['status'] === 'rolled_back') ? self::SUCCESS : self::FAILURE;
            }

            $status = $updates->status(true);
            $this->components->twoColumnDetail('Installed', 'v'.$status['current']);
            $this->components->twoColumnDetail('Latest', $status['latest'] ? 'v'.$status['latest'] : ($status['error'] ?? 'unknown'));

            if (! $status['available']) {
                $this->components->info($status['error'] ?? 'LaraFire is up to date.');

                return $status['error'] ? self::FAILURE : self::SUCCESS;
            }

            $compat = $status['compatibility'] ?? ['applicable' => true, 'checks' => [], 'reason' => null];
            $this->newLine();
            $this->line('<options=bold>Compatibility with this project:</>');
            foreach ($compat['checks'] as $check) {
                $mark = $check['ok'] ? ($check['level'] === 'warn' ? '<fg=yellow>!</>' : '<fg=green>✓</>') : '<fg=red>✗</>';
                $this->line("  {$mark} {$check['label']}: ".str_replace('→', '->', $check['detail']));
            }

            if (! $compat['applicable']) {
                $this->newLine();
                $this->components->error("LaraFire v{$status['latest']} cannot be installed on this project: {$compat['reason']}");

                return self::FAILURE;
            }

            if ($this->option('check')) {
                $this->components->warn("LaraFire v{$status['latest']} is available. Run: php artisan larafire:update");

                return self::SUCCESS;
            }

            $this->newLine();
            $this->line('<options=bold>This update will:</>');
            foreach ($updates->plan() as $item) {
                $this->line('  • <info>'.str_replace('→', '->', $item['title'])."</info> - {$item['detail']}");
            }
            $this->newLine();

            if (! $this->option('force') && ! $this->confirm("Update LaraFire to v{$status['latest']} now?", true)) {
                return self::SUCCESS;
            }

            $updates->start(get_current_user(), true);

            // All steps run in this process: after the download the new package may not contain
            // this updater, so the rest (and any restore) must use the code already in memory.
            foreach (LarafireUpdateService::STEPS as $key => $label) {
                $this->components->task($label, fn () => $this->taskResult(! in_array($updates->runStep($key)['status'], ['failed', 'blocked'], true)));

                if ($updates->progress()['status'] === 'blocked') {
                    $this->components->error($updates->progress()['message'] ?? 'Update not applicable.');

                    return self::FAILURE;
                }

                if ($updates->progress()['status'] === 'failed') {
                    $this->components->error($updates->progress()['message'] ?? 'Update failed.');
                    $this->components->task('Restoring previous version & settings', fn () => $this->taskResult($updates->rollback()['status'] === 'rolled_back'));
                    $this->report($updates->progress());

                    return self::FAILURE;
                }
            }

            $this->report($updates->progress());

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Laravel 12.40+ tasks expect a TaskResult value; older versions a bool.
     */
    private function taskResult(bool $ok): mixed
    {
        $enum = \Illuminate\Console\View\TaskResult::class;

        if (! enum_exists($enum)) {
            return $ok;
        }

        return $ok ? $enum::Success->value : $enum::Failure->value;
    }

    /**
     * @param  array<string, mixed>  $progress
     */
    private function report(array $progress): void
    {
        $message = (string) ($progress['message'] ?? '');

        match ($progress['status'] ?? null) {
            'succeeded' => $this->components->info($message),
            'rolled_back', 'blocked' => $this->components->warn($message),
            default => $this->components->error($message ?: 'Update did not finish.'),
        };
    }
}
