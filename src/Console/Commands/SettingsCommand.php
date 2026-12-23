<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Support\SettingsCatalog;
use Larafire\Support\SettingsValidationException;

/**
 * The Settings page in the terminal: show every setting, read one, or change one. The keys and
 * how they save live in SettingsCatalog, shared with the management API (/settings).
 *
 *   php artisan larafire:settings
 *   php artisan larafire:settings get profile
 *   php artisan larafire:settings set profile standard
 *   php artisan larafire:settings set country.block "CN, RU"
 */
class SettingsCommand extends Command
{
    use Concerns\RespectsCliMode;

    protected $signature = 'larafire:settings
                            {action=show : show, get or set}
                            {key? : A setting key (larafire:settings lists them)}
                            {value? : The new value, for set (on/off, a choice, a number or a comma-separated list)}
                            {--json : show / get: print JSON}';

    protected $description = 'Show or change LaraFire settings from the terminal (the Settings page)';

    public function handle(): int
    {
        \Larafire\Support\Tenancy::abortUnlessCentral();

        $catalog = SettingsCatalog::make();
        $definitions = $catalog->definitions();
        $action = strtolower((string) $this->argument('action'));
        $key = (string) $this->argument('key');

        if ($action === 'show' || ($action === 'get' && $key === '')) {
            return $this->show($catalog);
        }

        if (! in_array($action, ['get', 'set'], true)) {
            $this->components->error('Unknown action "'.$action.'". Use show, get or set.');

            return self::INVALID;
        }

        if (! isset($definitions[$key])) {
            $this->components->error('Unknown setting "'.$key.'". Run php artisan larafire:settings to list them.');

            return self::INVALID;
        }

        if ($action === 'get') {
            $value = $catalog->get($key);
            $this->option('json')
                ? $this->line((string) json_encode([$key => $value]))
                : $this->line($this->display($value));

            return self::SUCCESS;
        }

        if ($this->argument('value') === null) {
            $this->components->error('Give the new value: php artisan larafire:settings set '.$key.' <value>');
            $this->line('  '.$definitions[$key]['help']);

            return self::INVALID;
        }

        try {
            $result = $catalog->change([$key => (string) $this->argument('value')], 'from the terminal');
        } catch (SettingsValidationException $exception) {
            $this->components->error($exception->errors[$key] ?? $exception->getMessage());
            $this->line('  '.$definitions[$key]['help']);

            return self::INVALID;
        }

        $change = $result['changed'][$key];
        $this->components->twoColumnDetail($key, $this->display($change['old']).' -> <fg=green>'.$this->display($change['new']).'</>');

        foreach ($result['notes'] as $note) {
            $this->components->warn($note);
        }

        return self::SUCCESS;
    }

    private function show(SettingsCatalog $catalog): int
    {
        if ($this->option('json')) {
            $this->line((string) json_encode($catalog->values(), JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->components->info('LaraFire settings');
        $group = null;

        foreach ($catalog->definitions() as $key => $definition) {
            if ($definition['group'] !== $group) {
                $group = $definition['group'];
                $this->newLine();
                $this->line('  <fg=cyan;options=bold>'.$group.'</>');
            }

            $this->components->twoColumnDetail($key.' <fg=gray>'.$definition['hint'].'</>', $this->display(($definition['get'])()));
        }

        $this->newLine();
        $this->line('  <fg=gray>Change one: php artisan larafire:settings set <key> <value>   e.g. set profile standard</>');

        return self::SUCCESS;
    }

    private function display(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'on' : 'off',
            is_array($value) => $value === [] ? '—' : implode(', ', $value),
            $value === null || $value === '' => '—',
            default => (string) $value,
        };
    }
}
