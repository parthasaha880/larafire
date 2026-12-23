<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Support\FakeData;

class LoadFakeDataCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:loadfakedata
                            {--force : Replace any existing Larafire fake rows without prompting}';

    protected $description = 'Seed the exact Larafire demo IP lists and attack logs';

    public function handle(FakeData $fakeData): int
    {
        $existing = $fakeData->counts();

        if (($existing['ips'] > 0 || $existing['logs'] > 0) && ! $this->option('force')) {
            $this->components->warn(sprintf(
                'Found existing fake data (%d IPs, %d logs). It will be replaced.',
                $existing['ips'],
                $existing['logs'],
            ));

            $confirmed = function_exists('Laravel\\Prompts\\confirm')
                ? (bool) \Laravel\Prompts\confirm('Replace existing Larafire fake data?', true)
                : (bool) $this->confirm('Replace existing Larafire fake data?', true);

            if (! $confirmed) {
                $this->components->info('Load cancelled.');

                return self::SUCCESS;
            }
        }

        $result = $fakeData->load();

        $this->components->info(sprintf(
            'Loaded Larafire fake data: %d IP entries, %d attack logs.',
            $result['ips'],
            $result['logs'],
        ));
        $this->components->bulletList([
            'Tagged IP reasons with "'.FakeData::REASON_PREFIX.'"',
            'Tagged logs with user-agent "'.FakeData::USER_AGENT.'"',
            'Remove later with: php artisan larafire:removefakedata',
        ]);

        return self::SUCCESS;
    }
}
