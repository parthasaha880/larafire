<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Services\FirewallBackup;

class BackupCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:backup
                            {action=create : create or restore}
                            {file? : Backup file (default for create: storage/app/larafire/backups/…json)}
                            {--force : Restore without asking}';

    protected $description = 'Back up or restore LaraFire settings, rules and IP lists';

    public function handle(FirewallBackup $backup): int
    {
        if (strtolower((string) $this->argument('action')) === 'restore') {
            $file = (string) $this->argument('file');

            if ($file === '' || ! is_file($file)) {
                $this->error('Give the backup file: php artisan larafire:backup restore path/to/backup.json');

                return self::FAILURE;
            }

            if (! $this->option('force') && ! $this->confirm('Restore this backup? Settings are replaced; rules and IPs are added.', true)) {
                return self::SUCCESS;
            }

            $data = json_decode((string) file_get_contents($file), true);

            try {
                $result = $backup->restore(is_array($data) ? $data : []);
            } catch (\InvalidArgumentException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $this->components->info(sprintf('Restored %d settings, %d rules (%d already there), %d IPs.', $result['settings'], $result['rules']['created'], $result['rules']['skipped'], $result['ips']));

            return self::SUCCESS;
        }

        $file = $this->argument('file') ?: storage_path('app/larafire/backups/larafire-backup-'.now()->format('Ymd-His').'.json');

        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }

        file_put_contents($file, json_encode($backup->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL);
        $this->components->info('Backup written to '.$file);
        $this->line('  Secrets in it are encrypted with this app\'s APP_KEY: restore on an app with the same key.');

        return self::SUCCESS;
    }
}
