<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallSetting;
use Larafire\Support\LarafireModes;

/**
 * Choose how LaraFire is managed: GUI mode (admin pages), CLI mode (artisan commands) or both.
 * Always available, whatever the modes are, so the server can switch them back.
 */
class ModeCommand extends Command
{
    protected $signature = 'larafire:mode
                            {mode? : gui, cli or both. Without --enable/--disable, switches to that mode only}
                            {--enable : Turn this mode on and keep the other as it is}
                            {--disable : Turn this mode off and keep the other as it is}';

    protected $description = 'Switch between GUI mode (admin pages) and CLI mode (artisan commands), or use both';

    public function handle(): int
    {
        $mode = strtolower(trim((string) $this->argument('mode')));

        if ($mode === '') {
            return $this->call('larafire:mode:status');
        }

        if (! in_array($mode, ['gui', 'cli', 'both'], true)) {
            $this->components->error('Unknown mode "'.$mode.'". Use gui, cli or both.');

            return self::INVALID;
        }

        if ($this->option('enable') && $this->option('disable')) {
            $this->components->error('Use either --enable or --disable, not both.');

            return self::INVALID;
        }

        if ($mode === 'both' && $this->option('disable')) {
            $this->components->error('At least one mode must stay on. Use larafire:mode gui or larafire:mode cli to keep one.');

            return self::INVALID;
        }

        $before = LarafireModes::current();
        [$gui, $cli] = match (true) {
            $mode === 'both' => [true, true],
            (bool) $this->option('enable') => $mode === 'gui' ? [true, $before['cli']] : [$before['gui'], true],
            (bool) $this->option('disable') => $mode === 'gui' ? [false, $before['cli']] : [$before['gui'], false],
            default => [$mode === 'gui', $mode === 'cli'], // "switch to": that mode only
        };

        try {
            LarafireModes::save($gui, $cli);
        } catch (\InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (\Throwable $exception) {
            $this->components->error('Could not save the modes: '.$exception->getMessage().' (run php artisan migrate first?)');

            return self::FAILURE;
        }

        FirewallSetting::forgetCache();
        $after = LarafireModes::current();

        if ($after !== $before) {
            FirewallAuditLog::record('modes.updated', 'Management mode: '.LarafireModes::label($after).' (was '.LarafireModes::label($before).')', 'settings', null, $before, $after);
        }

        $this->components->info('LaraFire mode: '.LarafireModes::label($after).'.');
        $this->components->twoColumnDetail('GUI mode (admin pages)', $after['gui'] ? '<fg=green>on</>' : '<fg=yellow>off</>');
        $this->components->twoColumnDetail('CLI mode (artisan commands)', $after['cli'] ? '<fg=green>on</>' : '<fg=yellow>off</>');

        if (! $after['gui']) {
            $this->line('  The admin pages now show how to turn them back on. Protection is not affected.');
        }

        if (! $after['cli']) {
            $this->line('  Management commands now refuse to run; larafire:mode, mode:status, install, update and help still work,');
            $this->line('  and the scheduler still refreshes feeds, updates rules and sends scheduled reports.');
        }

        return self::SUCCESS;
    }
}
