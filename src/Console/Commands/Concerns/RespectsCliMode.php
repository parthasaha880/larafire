<?php

namespace Larafire\Console\Commands\Concerns;

use Larafire\Support\LarafireModes;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Management commands are CLI mode. With CLI mode off (php artisan larafire:mode gui) they stop
 * with a message instead of running. Work the scheduler starts on its own (nightly feeds, rule
 * updates, scheduled reports) still runs: such a command overrides allowedWhenCliOff().
 *
 * larafire:mode, larafire:mode:status, larafire:install, larafire:uninstall, larafire:help and
 * larafire:update never use this trait, so the modes can always be changed from the server.
 */
trait RespectsCliMode
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (! LarafireModes::cli() && ! $this->allowedWhenCliOff()) {
            $this->components->error('LaraFire CLI mode is off, so '.$this->getName().' is disabled');
            $this->line('  Manage LaraFire in the web interface, or turn CLI mode on with: <fg=cyan>php artisan larafire:mode cli --enable</>');

            return self::FAILURE;
        }

        return parent::execute($input, $output);
    }

    /** Whether this run may go ahead while CLI mode is off (scheduled maintenance). */
    protected function allowedWhenCliOff(): bool
    {
        return false;
    }
}
