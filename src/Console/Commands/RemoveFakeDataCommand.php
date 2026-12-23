<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Support\FakeData;

class RemoveFakeDataCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:removefakedata
                            {--force : Skip confirmation}';

    protected $description = 'Remove only the exact Larafire fake IP lists and attack logs';

    public function handle(FakeData $fakeData): int
    {
        $existing = $fakeData->counts();

        if ($existing['ips'] === 0 && $existing['logs'] === 0) {
            $this->components->info('No Larafire fake data found.');

            return self::SUCCESS;
        }

        $this->components->warn(sprintf(
            'This will delete %d fake IP entries and %d fake attack logs.',
            $existing['ips'],
            $existing['logs'],
        ));

        if (! $this->option('force')) {
            $confirmed = function_exists('Laravel\\Prompts\\confirm')
                ? (bool) \Laravel\Prompts\confirm('Remove Larafire fake data?', false)
                : (bool) $this->confirm('Remove Larafire fake data?', false);

            if (! $confirmed) {
                $this->components->info('Remove cancelled.');

                return self::SUCCESS;
            }
        }

        $result = $fakeData->remove();

        $this->components->info(sprintf(
            'Removed Larafire fake data: %d IP entries, %d attack logs.',
            $result['ips'],
            $result['logs'],
        ));

        return self::SUCCESS;
    }
}
