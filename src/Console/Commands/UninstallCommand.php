<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Larafire\Support\EnvEditor;
use Larafire\Support\FirewallAccess;
use Larafire\Support\FoundationDetector;

class UninstallCommand extends Command
{
    protected $signature = 'larafire:uninstall
                            {--force : Skip confirmation prompts}
                            {--keep-data : Do not drop firewall database tables}
                            {--keep-config : Keep published config and views}
                            {--remove-foundation : Also remove Modules/Firewall bridge and disable module}';

    protected $description = 'Uninstall Larafire published assets and env settings';

    /**
     * @var list<string>
     */
    private array $envKeys = [
        'FIREWALL_ENABLED',
        'FIREWALL_RUNTIME',
        'FIREWALL_RUNTIME_ENGINE',
        'FIREWALL_RUNTIME_BINARY_GO',
        'FIREWALL_RUNTIME_BINARY_RUST',
        'FIREWALL_RUNTIME_FALLBACK',
        'FIREWALL_FRONTEND',
        'FIREWALL_JSON_BLOCK',
        'FIREWALL_UI_LAYOUT',
        'FIREWALL_HOST_LAYOUT',
        'FIREWALL_UI_MODULE_ROUTE',
        'FIREWALL_UI_MODULE_LABEL',
        'FIREWALL_OWN_COMPONENTS',
        'FIREWALL_LOCALES',
        'FIREWALL_LOCALE',
        'FIREWALL_NATIVE_DIGITS',
        'FIREWALL_ROUTE_PREFIX',
        'FIREWALL_AUTH_MODE',
        'FIREWALL_PERMISSIONS_ENABLED',
        'FIREWALL_WHITELIST',
        'FIREWALL_NOTIFY_MAIL',
        'FIREWALL_NOTIFY_MAIL_TO',
        'FIREWALL_IPINFO_TOKEN',
        'FIREWALL_CHANNEL_WEB',
        'FIREWALL_CHANNEL_MOBILE',
        'FIREWALL_CHANNEL_API',
        'FIREWALL_UNKNOWN_CHANNELS',
        'FIREWALL_MIDDLEWARE_GROUPS',
        'FIREWALL_AUTO_ATTACH',
        'FIREWALL_PAGINATION',
        'FIREWALL_USER_MODEL',
    ];

    /**
     * @var list<string>
     */
    private array $tables = [
        'firewall_logs',
        'firewall_ips',
        'firewall_rules',
        'firewall_settings',
    ];

    public function handle(EnvEditor $env, FoundationDetector $foundation): int
    {
        $this->components->warn('This will uninstall Larafire from the host application.');

        if (! $this->option('force')) {
            $confirmed = function_exists('Laravel\\Prompts\\confirm')
                ? (bool) \Laravel\Prompts\confirm('Continue with Larafire uninstall?', false)
                : (bool) $this->confirm('Continue with Larafire uninstall?', false);

            if (! $confirmed) {
                $this->components->info('Uninstall cancelled.');

                return self::SUCCESS;
            }
        }

        if (! $this->option('keep-config')) {
            $this->removePublishedFiles();
        } else {
            $this->components->twoColumnDetail('Config / views', 'kept (--keep-config)');
        }

        $this->removeEnvKeys($env);
        $this->removeRuntimeStubs();

        if ($this->option('remove-foundation')) {
            $this->removeFoundationBridge($foundation);
        }

        if (! $this->option('keep-data')) {
            $this->dropTables();
        } else {
            $this->components->twoColumnDetail('Database tables', 'kept (--keep-data)');
        }

        FirewallAccess::forgetPermissionsCache();

        $this->newLine();
        $this->components->info('Manual cleanup still required');
        $steps = [
            'Remove Firewall middleware from bootstrap/app.php (any web/mobile/api/custom groups)',
            'composer remove parthasaha880/larafire',
            'php artisan optimize:clear',
        ];

        if (! $this->option('remove-foundation') && is_dir($foundation->firewallModulePath())) {
            $steps[] = 'Optional: php artisan larafire:uninstall --remove-foundation';
        }

        $this->components->bulletList($steps);

        $this->components->success('Larafire uninstall finished.');

        return self::SUCCESS;
    }

    private function removeFoundationBridge(FoundationDetector $foundation): void
    {
        $modulePath = $foundation->firewallModulePath();

        if (is_dir($modulePath)) {
            File::deleteDirectory($modulePath);
            $this->components->twoColumnDetail('Removed', $modulePath);
        }

        $statusesPath = $foundation->modulesStatusesPath();

        if (is_file($statusesPath)) {
            $statuses = json_decode((string) file_get_contents($statusesPath), true);

            if (is_array($statuses) && array_key_exists('Firewall', $statuses)) {
                unset($statuses['Firewall']);
                file_put_contents(
                    $statusesPath,
                    json_encode($statuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL
                );
                $this->components->twoColumnDetail('modules_statuses.json', 'Firewall removed');
            }
        }
    }

    private function removePublishedFiles(): void
    {
        $paths = [
            config_path('firewall.php'),
            resource_path('views/vendor/firewall'),
            lang_path('vendor/firewall'),
        ];

        foreach ($paths as $path) {
            if (is_file($path)) {
                unlink($path);
                $this->components->twoColumnDetail('Removed file', $path);
            } elseif (is_dir($path)) {
                $this->deleteDirectory($path);
                $this->components->twoColumnDetail('Removed dir', $path);
            }
        }
    }

    private function removeEnvKeys(EnvEditor $env): void
    {
        if ($env->remove($this->envKeys)) {
            $this->components->twoColumnDetail('.env', 'Larafire keys removed');
        } else {
            $this->components->warn('Could not update .env (missing or not writable).');
        }
    }

    private function removeRuntimeStubs(): void
    {
        foreach (['GO', 'RUST'] as $engine) {
            $readme = base_path('bin/LARAFIRE_'.$engine.'.md');

            if (is_file($readme)) {
                unlink($readme);
                $this->components->twoColumnDetail('Removed', $readme);
            }
        }
    }

    private function dropTables(): void
    {
        if (! $this->option('force')) {
            $drop = function_exists('Laravel\\Prompts\\confirm')
                ? (bool) \Laravel\Prompts\confirm('Drop firewall database tables?', false)
                : (bool) $this->confirm('Drop firewall database tables?', false);

            if (! $drop) {
                $this->components->twoColumnDetail('Database tables', 'kept');

                return;
            }
        }

        Schema::disableForeignKeyConstraints();

        foreach ($this->tables as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
                $this->components->twoColumnDetail('Dropped table', $table);
            }
        }

        Schema::enableForeignKeyConstraints();

        // Clear migration rows so reinstall can migrate again.
        if (Schema::hasTable('migrations')) {
            foreach ([
                '2026_03_26_100000_create_firewall_tables',
                '2026_03_26_110000_create_firewall_rules_table',
                '2026_12_09_190833_add_channel_to_firewall_logs_table',
            ] as $migration) {
                \Illuminate\Support\Facades\DB::table('migrations')
                    ->where('migration', $migration)
                    ->delete();
            }
        }
    }

    private function deleteDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = scandir($directory) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$item;

            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}
