<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Larafire\Services\LarafireUpdateService;
use Larafire\Support\BootstrapAppPatcher;
use Larafire\Support\EnvEditor;
use Larafire\Support\FirewallAccess;
use Larafire\Support\FoundationDetector;
use Larafire\Support\LarafireVersion;
use Larafire\Support\LegacyFirewallModule;
use Symfony\Component\Process\Process;
use Throwable;

class UninstallCommand extends Command
{
    protected $signature = 'larafire:uninstall
                            {--force : Skip confirmation prompts}
                            {--keep-data : Do not drop firewall database tables}
                            {--keep-config : Keep published config and views}
                            {--remove-foundation : Also remove Modules/Firewall bridge and disable module}
                            {--keep-package : Keep parthasaha880/larafire in composer.json (do not run composer remove)}
                            {--restore-legacy-module : Put back the old Modules/Firewall module that larafire:install replaced}';

    protected $description = 'Uninstall Larafire: published files, env settings, tables and the Composer package';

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
        'FIREWALL_GUI',
        'FIREWALL_CLI',
        'FIREWALL_HOST_LAYOUT',
        'FIREWALL_HOST_COMPONENT',
        'FIREWALL_HOST_SLOT',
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
        'FIREWALL_MAIL_SOURCE',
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
        'firewall_mcp_logs',
        'firewall_logs',
        'firewall_ip_histories',
        'firewall_ips',
        'firewall_rules',
        'firewall_settings',
    ];

    public function handle(EnvEditor $env, FoundationDetector $foundation): int
    {
        $removePackage = ! $this->option('keep-package');

        $this->components->warn('This will uninstall Larafire from the host application'
            .($removePackage ? ' and remove '.LarafireVersion::PACKAGE.' from composer.json.' : '.'));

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

        $legacyBackup = $this->legacyBackupToRestore();

        // The bridge's sidebar links point at package routes, so it goes with the package.
        if ($this->option('remove-foundation') || $removePackage || $legacyBackup !== null) {
            $this->removeFoundationBridge($foundation);
        }

        if ($legacyBackup !== null) {
            if (LegacyFirewallModule::restore($legacyBackup)) {
                $this->components->twoColumnDetail('Old Modules/Firewall module', 'restored and enabled');
                if (str_contains((string) @file_get_contents(base_path('bootstrap/app.php')), 'Modules\\Firewall\\')) {
                    $this->components->twoColumnDetail('bootstrap/app.php', 'old module middleware lines restored');
                } else {
                    $this->components->warn('Re-add the old module\'s middleware lines to bootstrap/app.php (bootstrap/app.php was edited since install). '
                        .'The original is in '.$legacyBackup.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php');
                }
            } else {
                $this->components->warn('Could not restore the old module from '.$legacyBackup.' (Modules/Firewall still exists?).');
                $legacyBackup = null;
            }
        }

        if ($legacyBackup !== null) {
            // The restored module uses the same tables.
            $this->components->twoColumnDetail('Database tables', 'kept (used by the restored module)');
        } elseif (! $this->option('keep-data')) {
            $this->dropTables();
        } else {
            $this->components->twoColumnDetail('Database tables', 'kept (--keep-data)');
        }

        FirewallAccess::forgetPermissionsCache();

        $steps = [];

        // The Firewall entry larafire:menu --install added to a starter-kit sidebar.
        $kit = \Larafire\Support\StarterKitMenu::detect();
        if ($kit !== null && \Larafire\Support\StarterKitMenu::remove() === 'removed') {
            $this->components->twoColumnDetail('Sidebar Firewall entry', 'removed from '.\Larafire\Support\StarterKitMenu::relative($kit['file']));
            if (\Larafire\Support\StarterKitMenu::needsBuild($kit['kind'])) {
                $steps[] = (new \Larafire\Support\AssetBuilder)->command().' (the sidebar changed)';
            }
        }

        // bootstrap/app.php must not reference LaraFire classes once the package is gone, or every
        // request fails with "Target class [Larafire\\Http\\Middleware\\Firewall] does not exist".
        $bootstrapClean = $this->cleanBootstrapApp();

        if (! $bootstrapClean) {
            $steps[] = 'Remove the remaining Larafire\\ lines from bootstrap/app.php';
        }

        if ($removePackage && ! $bootstrapClean) {
            $this->components->warn('Kept '.LarafireVersion::PACKAGE.' installed: bootstrap/app.php still uses its classes and the site would stop working without it. '
                .'Remove those lines, then run composer remove '.LarafireVersion::PACKAGE.'.');
            $removePackage = false;
        }

        // Last step: it deletes the code that is running right now.
        $packageRemoved = $removePackage ? $this->removeComposerPackage() : null;

        if ($packageRemoved === false) {
            $steps[] = 'composer remove '.LarafireVersion::PACKAGE;
        }

        $steps[] = 'php artisan optimize:clear';

        $this->newLine();
        $this->components->info('Remaining steps');
        $this->components->bulletList($steps);

        $this->components->success('Larafire uninstall finished.');

        return self::SUCCESS;
    }

    /**
     * Run `composer remove` when the package is in the root composer.json.
     * Returns null when there was nothing to remove, false when it failed.
     */
    private function removeComposerPackage(): ?bool
    {
        $package = LarafireVersion::PACKAGE;
        $json = json_decode((string) @file_get_contents(base_path('composer.json')), true);
        $inRequire = isset($json['require'][$package]);
        $inDev = isset($json['require-dev'][$package]);

        if (! $inRequire && ! $inDev) {
            $this->components->twoColumnDetail('composer.json', "{$package} not listed — nothing to remove");

            return null;
        }

        // Make sure everything this process still needs is loaded before the files disappear.
        foreach ([Process::class, \Symfony\Component\Process\Pipes\WindowsPipes::class, \Symfony\Component\Process\Pipes\UnixPipes::class,
            \Symfony\Component\Process\ExecutableFinder::class, \Symfony\Component\Process\PhpExecutableFinder::class] as $class) {
            class_exists($class);
        }

        try {
            $command = array_merge(
                app(LarafireUpdateService::class)->composerCommand(),
                ['remove', $package, '--no-interaction', '--no-ansi'],
                $inDev && ! $inRequire ? ['--dev'] : [],
            );

            $this->components->info('Removing '.$package.' with Composer…');
            $process = new Process($command, base_path(), ['COMPOSER_NO_INTERACTION' => '1'], null, 900.0);
            $process->run(function (string $type, string $buffer): void {
                $this->output->write($buffer);
            });

            if (! $process->isSuccessful()) {
                $this->components->error('composer remove failed (exit code '.$process->getExitCode().').');

                return false;
            }

            $this->components->twoColumnDetail('composer.json', "{$package} removed");

            return true;
        } catch (Throwable $e) {
            $this->components->error('Could not run Composer: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Strip LaraFire middleware lines from bootstrap/app.php. True when no reference is left.
     */
    private function cleanBootstrapApp(): bool
    {
        $patcher = new BootstrapAppPatcher;

        if (! $patcher->referencesLarafire()) {
            return true;
        }

        $result = $patcher->removeLarafireMiddleware(storage_path('app'.DIRECTORY_SEPARATOR.'larafire'));

        if ($result['changed']) {
            $this->components->twoColumnDetail('bootstrap/app.php', count($result['removed']).' LaraFire line(s) removed');
            if ($result['backup']) {
                $this->components->twoColumnDetail('bootstrap/app.php backup', $result['backup']);
            }
        }

        foreach ($result['leftovers'] as $line) {
            $this->components->warn('bootstrap/app.php still references LaraFire — '.$line);
        }

        return $result['leftovers'] === [];
    }

    /**
     * Backup folder of the old module larafire:install replaced, when it should be put back.
     */
    private function legacyBackupToRestore(): ?string
    {
        $backup = LegacyFirewallModule::latestBackup();

        if ($backup === null) {
            if ($this->option('restore-legacy-module')) {
                $this->components->warn('No backup of an old Modules/Firewall module was found in storage/app/larafire.');
            }

            return null;
        }

        if ($this->option('restore-legacy-module')) {
            return $backup;
        }

        if ($this->option('force') || ! $this->input->isInteractive()) {
            $this->components->twoColumnDetail('Old module backup', 'kept in '.$backup.' (use --restore-legacy-module)');

            return null;
        }

        return $this->confirm('larafire:install replaced an older Modules/Firewall module. Restore it?', false) ? $backup : null;
    }

    private function removeFoundationBridge(FoundationDetector $foundation): void
    {
        $modulePath = $foundation->firewallModulePath();

        // Only ever delete LaraFire's thin bridge (provider + menu + permissions). A full
        // Modules/Firewall with its own controllers/routes belongs to the host app.
        if (is_dir($modulePath) && ! LegacyFirewallModule::isBridge($modulePath)) {
            $this->components->warn("Kept {$modulePath}: it is a full module, not the Larafire bridge.");

            return;
        }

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
                '2026_12_13_120000_add_history_to_firewall_ips_table',
                '2026_12_13_130000_add_channels_to_firewall_rules_table',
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
