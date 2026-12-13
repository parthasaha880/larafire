<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Services\LarafireUpdateService;
use Throwable;

/**
 * Runs one web-update step outside the HTTP request, so Composer can take longer
 * than the web server or proxy timeout.
 */
class UpdateRunCommand extends Command
{
    protected $signature = 'larafire:update-run {step : Update step name, or rollback}';

    protected $description = 'Run a LaraFire web update step in the background';

    protected $hidden = true;

    public function handle(LarafireUpdateService $updates): int
    {
        $step = (string) $this->argument('step');

        try {
            if ($step === 'rollback') {
                $updates->rollback();

                return self::SUCCESS;
            }

            if (! array_key_exists($step, LarafireUpdateService::STEPS)) {
                $this->error('Unknown update step.');

                return self::FAILURE;
            }

            LarafireUpdateService::runsToCompletion($step)
                ? $updates->runFrom($step)
                : $updates->runStep($step);

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
