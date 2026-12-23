<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Services\Crs\CrsImporter;
use Larafire\Services\Crs\CrsSource;

class CrsCommand extends Command
{
    use Concerns\RespectsCliMode;
    protected $signature = 'larafire:crs
                            {action=status : status, import, update, paranoia, mode or remove}
                            {value? : import: a CRS folder, .zip, .tar.gz or .conf file; paranoia: 1–4; mode: score, log or block}
                            {--force : update: reinstall even when the newest release is installed}';

    protected $description = 'Import and manage the OWASP Core Rule Set';

    public function handle(CrsImporter $importer, CrsSource $source): int
    {
        try {
            return match (strtolower((string) $this->argument('action'))) {
                'import' => $this->import($importer, $source),
                'update' => $this->report($importer->update((bool) $this->option('force'))['message']),
                'paranoia' => $this->report(sprintf('Paranoia level %d; %d rules switched.', (int) $this->argument('value'), $importer->setParanoia((int) $this->argument('value')))),
                'mode' => $this->report(sprintf('Mode %s; %d rules changed.', (string) $this->argument('value'), $importer->setMode((string) $this->argument('value')))),
                'remove' => $this->remove($importer),
                default => $this->status($importer),
            };
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function import(CrsImporter $importer, CrsSource $source): int
    {
        $path = (string) $this->argument('value');

        if ($path === '' || ! file_exists($path)) {
            $this->error('Give the path of a CRS rules folder, a release .zip / .tar.gz, or a .conf file. To download the newest release: php artisan larafire:crs update');

            return self::FAILURE;
        }

        $files = [];

        if (is_dir($path)) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (preg_match('/\.(conf|data)$/i', $file->getFilename()) === 1 && $file->getSize() <= 4 * 1024 * 1024) {
                    $files[str_replace('\\', '/', substr($file->getPathname(), strlen($path) + 1))] = (string) file_get_contents($file->getPathname());
                }
            }
        } elseif (preg_match('/\.(zip|tar\.gz|tgz)$/i', $path) === 1) {
            $files = $source->fromArchive($path, str_ends_with(strtolower($path), '.zip') ? 'zip' : 'tgz');
        } else {
            $files[basename($path)] = (string) file_get_contents($path);
        }

        return $this->report($importer->import($files)['message']);
    }

    private function status(CrsImporter $importer): int
    {
        $settings = $importer->settings();
        $status = $importer->status();

        if ($status['total'] === 0) {
            $this->line('The OWASP Core Rule Set is not installed. Install it: php artisan larafire:crs update');

            return self::SUCCESS;
        }

        $this->line(sprintf('OWASP CRS %s · paranoia level %d · mode %s · %d of %d rules on', $settings['version'], $settings['paranoia'], $settings['mode'], $status['enabled'], $status['total']));
        $this->table(['Level', 'Rules', 'On'], array_map(
            static fn (int $level, array $row): array => [$level, $row['total'], $row['enabled']],
            array_keys($status['levels']),
            $status['levels'],
        ));

        foreach ($settings['skipped'] as $why => $count) {
            $this->line(sprintf('  not usable here: %s (%d)', $why, $count));
        }

        return self::SUCCESS;
    }

    private function remove(CrsImporter $importer): int
    {
        if ($this->input->isInteractive() && ! $this->confirm('Delete every Core Rule Set rule?')) {
            return self::SUCCESS;
        }

        return $this->report($importer->remove().' Core Rule Set rules removed.');
    }

    private function report(string $message): int
    {
        $this->info($message);

        return self::SUCCESS;
    }
}
