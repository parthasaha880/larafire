<?php

namespace Larafire\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Larafire\Models\FirewallRule;
use Larafire\Models\FirewallSetting;
use Larafire\Support\LarafireVersion;
use Larafire\Support\LegacyFirewallModule;
use Larafire\Support\VersionConstraint;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Checks Packagist for new LaraFire releases and runs a step-by-step, self-restoring update.
 *
 * Every step runs in its own request/command call, so steps after the Composer download
 * already execute the NEW package code. Progress lives in a JSON state file so the UI can
 * poll it and a failed run can be restored (from the web or `larafire:update --rollback`).
 */
final class LarafireUpdateService
{
    public const STEPS = [
        'preflight' => 'Checking requirements',
        'backup' => 'Backing up current settings',
        'download' => 'Downloading & installing new version',
        'migrate' => 'Updating database',
        'finalize' => 'Refreshing caches',
        'verify' => 'Verifying installation',
    ];

    /** Tables holding Firewall settings that are backed up and restored. */
    public const BACKUP_TABLES = ['firewall_settings', 'firewall_rules'];

    private const CACHE_KEY = 'larafire.updates.latest';

    private const STALE_LOCK_SECONDS = 3600;

    /* ---------------------------------------------------------------------
     | Version check
     * -------------------------------------------------------------------*/

    /**
     * @return array{enabled: bool, current: string, latest: ?string, available: bool, checked_at: ?string,
     *               error: ?string, web_update: bool, dev_install: bool, release_url: ?string, compare_url: ?string}
     */
    public function status(bool $refresh = false, bool $allowRemote = true): array
    {
        $enabled = (bool) config('firewall.updates.check', true);
        $current = LarafireVersion::current();
        $latest = $enabled ? $this->latest($refresh, $allowRemote) : null;
        $version = $latest['version'] ?? null;
        $repo = $latest['repository'] ?? 'https://github.com/parthasaha880/larafire';

        $available = $version !== null && version_compare($version, $current, '>');

        return [
            'enabled' => $enabled,
            'current' => $current,
            'latest' => $version,
            'available' => $available,
            'compatibility' => $available ? $this->compatibility($version, $latest['require'] ?? null) : null,
            'checked_at' => $latest['checked_at'] ?? null,
            'error' => $latest['error'] ?? null,
            'web_update' => (bool) config('firewall.updates.web_update', true),
            'dev_install' => LarafireVersion::isDevelopmentInstall(),
            'release_url' => $version ? "{$repo}/releases/tag/v{$version}" : null,
            'compare_url' => $version ? "{$repo}/compare/v{$current}...v{$version}" : null,
        ];
    }

    /**
     * @return array{version: ?string, checked_at: string, error: ?string, repository: ?string}|null
     */
    public function latest(bool $refresh = false, bool $allowRemote = true): ?array
    {
        if (! $refresh) {
            $cached = Cache::get(self::CACHE_KEY);

            // Entries cached before requirement checks existed lack "require" — refresh those.
            $usable = is_array($cached) && (array_key_exists('require', $cached) || ! empty($cached['error']));

            if ($usable || ! $allowRemote) {
                return is_array($cached) ? $cached : null;
            }
        }

        try {
            $response = Http::timeout(6)->acceptJson()
                ->withHeaders(['User-Agent' => 'LaraFire-Updater/'.LarafireVersion::current()])
                ->get((string) config('firewall.updates.metadata_url'));

            if (! $response->successful()) {
                throw new RuntimeException('Update server responded with HTTP '.$response->status().'.');
            }

            $result = $this->parseMetadata((array) $response->json()) + ['checked_at' => now()->toIso8601String(), 'error' => null];
            $ttl = now()->addHours(max(1, (int) config('firewall.updates.check_interval_hours', 12)));
        } catch (Throwable $e) {
            $result = ['version' => null, 'repository' => null, 'require' => [], 'checked_at' => now()->toIso8601String(),
                'error' => 'Could not check for updates: '.Str::limit($e->getMessage(), 160)];
            $ttl = now()->addHour(); // retry sooner, but never slow every page load
        }

        Cache::put(self::CACHE_KEY, $result, $ttl);

        return $result;
    }

    /**
     * Highest stable version from Composer v2 (minified) package metadata.
     *
     * @return array{version: ?string, require: array<string, string>, repository: ?string}
     */
    public function parseMetadata(array $json): array
    {
        $entries = (array) ($json['packages'][LarafireVersion::PACKAGE] ?? []);
        $best = null;
        $repository = null;
        $require = [];
        $expanded = [];

        foreach ($entries as $entry) {
            // Minified format: each entry only lists fields that changed from the previous one
            // ("__unset" marks a field that no longer exists).
            foreach ((array) $entry as $field => $value) {
                if ($value === '__unset') {
                    unset($expanded[$field]);
                } else {
                    $expanded[$field] = $value;
                }
            }
            $version = (string) ($expanded['version'] ?? '');

            if (! LarafireVersion::isStable($version)) {
                continue;
            }

            $normalized = LarafireVersion::normalize($version);

            if ($best === null || version_compare($normalized, $best, '>')) {
                $best = $normalized;
                $repository = $expanded['source']['url'] ?? $repository;
                $require = (array) ($expanded['require'] ?? []);
            }
        }

        return [
            'version' => $best,
            'require' => $require,
            'repository' => $repository ? preg_replace('#\.git$#', '', (string) $repository) : null,
        ];
    }

    /* ---------------------------------------------------------------------
     | Compatibility (is the new version applicable to this installation?)
     * -------------------------------------------------------------------*/

    /**
     * Static checks against the release's composer requirements. The pre-update step also
     * runs `composer require --dry-run`, which has the final word on dependencies.
     *
     * @param  array<string, string>|null  $require
     * @return array{applicable: bool, reason: ?string, checks: list<array{label: string, ok: bool, level: string, detail: string}>}
     */
    public function compatibility(string $target, ?array $require): array
    {
        $current = LarafireVersion::current();
        $checks = [];
        $add = function (string $label, bool $ok, string $detail, string $level = '') use (&$checks): void {
            $checks[] = ['label' => larafire_t($label), 'ok' => $ok, 'level' => $level ?: ($ok ? 'ok' : 'error'), 'detail' => $detail];
        };

        $add('Newer release', version_compare($target, $current, '>'),
            "v{$target} replaces the installed v{$current}.");

        $fromMajor = (int) strtok($current, '.');
        $toMajor = (int) strtok($target, '.');
        $add('Same major version', $fromMajor === $toMajor, $fromMajor === $toMajor
            ? "Stays on {$toMajor}.x — no breaking changes expected."
            : "v{$toMajor} is a major upgrade with possible breaking changes. Follow the upgrade guide and update with Composer manually.");

        if ($require === null) {
            $add('Requirements', true, 'Not published by the update server — Composer verifies them before installing.', 'warn');
        } else {
            $php = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION;
            if (isset($require['php'])) {
                $ok = VersionConstraint::satisfies($php, $require['php']);
                $add('PHP version', $ok, $ok
                    ? "PHP {$php} meets {$require['php']}."
                    : "v{$target} needs PHP {$require['php']}; this server runs PHP {$php}.");
            }

            $laravel = $this->installedPackageVersion('laravel/framework') ?? $this->installedPackageVersion('illuminate/support');
            $laravelConstraint = $require['laravel/framework'] ?? $require['illuminate/support'] ?? collect($require)
                ->first(fn ($c, $name) => str_starts_with((string) $name, 'illuminate/'));

            if ($laravelConstraint !== null && $laravel !== null) {
                $ok = VersionConstraint::satisfies($laravel, (string) $laravelConstraint);
                $add('Laravel version', $ok, $ok
                    ? "Laravel {$laravel} meets {$laravelConstraint}."
                    : "v{$target} supports Laravel {$laravelConstraint}; this app runs Laravel {$laravel}.");
            }

            $missing = [];
            foreach (array_keys($require) as $name) {
                if (str_starts_with((string) $name, 'ext-') && ! extension_loaded(substr((string) $name, 4))) {
                    $missing[] = substr((string) $name, 4);
                }
            }
            if (collect(array_keys($require))->contains(fn ($n) => str_starts_with((string) $n, 'ext-'))) {
                $add('PHP extensions', $missing === [], $missing === []
                    ? 'All required PHP extensions are loaded.'
                    : 'Missing PHP extension(s): '.implode(', ', $missing).'.');
            }

            $updates = [];
            foreach ($require as $name => $constraint) {
                $name = (string) $name;
                if ($name === 'php' || str_starts_with($name, 'ext-') || str_starts_with($name, 'lib-')
                    || str_starts_with($name, 'illuminate/') || $name === 'laravel/framework') {
                    continue;
                }
                $installed = $this->installedPackageVersion($name);
                if ($installed === null) {
                    $updates[] = "{$name} (new)";
                } elseif (! VersionConstraint::satisfies($installed, (string) $constraint)) {
                    $updates[] = "{$name} {$installed} → {$constraint}";
                }
            }
            $add('Other dependencies', true, $updates === []
                ? 'Already satisfied.'
                : 'Composer will also install/update: '.implode(', ', $updates).'.', $updates === [] ? 'ok' : 'warn');
        }

        $failed = collect($checks)->first(fn (array $c) => ! $c['ok']);

        return [
            'applicable' => $failed === null,
            'reason' => $failed['detail'] ?? null,
            'checks' => $checks,
        ];
    }

    private function installedPackageVersion(string $package): ?string
    {
        if (! class_exists(\Composer\InstalledVersions::class) || ! \Composer\InstalledVersions::isInstalled($package)) {
            return null;
        }

        $pretty = (string) \Composer\InstalledVersions::getPrettyVersion($package);

        return VersionConstraint::normalize($pretty);
    }

    /* ---------------------------------------------------------------------
     | Plan (what is going to change)
     * -------------------------------------------------------------------*/

    /**
     * @return list<array{icon: string, title: string, detail: string}>
     */
    public function plan(?string $target = null): array
    {
        $status = $this->status(false, false);
        $target ??= $status['latest'];
        $published = function_exists('config_path') && is_file(config_path('firewall.php'));
        $publishedViews = function_exists('resource_path') && is_dir(resource_path('views/vendor/firewall'));

        $items = [
            ['icon' => 'ph-package', 'title' => larafire_t('LaraFire package v:from → v:to', ['from' => $status['current'], 'to' => $target]),
                'detail' => larafire_t('Downloaded from Packagist with Composer. Packages LaraFire depends on may update too.')],
            ['icon' => 'ph-file-code', 'title' => 'composer.json & composer.lock',
                'detail' => larafire_t('The LaraFire version constraint is raised to ^:version (future :major.x releases stay allowed).', ['version' => $target, 'major' => strtok((string) $target, '.')])],
            ['icon' => 'ph-database', 'title' => larafire_t('Database'),
                'detail' => larafire_t('Runs new LaraFire migrations only. Your app\'s own migrations are not touched.')],
            ['icon' => 'ph-gear', 'title' => larafire_t('Your settings are kept'),
                'detail' => larafire_t('Profile, rules, channels, IP lists and notifications carry over; new options get safe defaults.')],
            ['icon' => 'ph-archive', 'title' => larafire_t('Temporary backup first'),
                'detail' => $published
                    ? larafire_t('Settings, rules, composer files and config/firewall.php are backed up and restored automatically if anything fails.')
                    : larafire_t('Settings, rules, composer files are backed up and restored automatically if anything fails.')],
            ['icon' => 'ph-eraser', 'title' => larafire_t('Caches'),
                'detail' => larafire_t('Compiled views are cleared; config and route caches are rebuilt if you use them.')],
        ];

        if ($publishedViews) {
            $items[] = ['icon' => 'ph-warning', 'title' => larafire_t('Published views are not overwritten'),
                'detail' => larafire_t('resources/views/vendor/firewall overrides the new UI. Re-publish them after the update to get UI changes.')];
        }

        return $items;
    }

    /* ---------------------------------------------------------------------
     | Run
     * -------------------------------------------------------------------*/

    /**
     * @return array<string, mixed>
     */
    public function start(?string $by = null, bool $fromCli = false): array
    {
        $state = $this->state();

        if ($this->isRunning($state)) {
            throw new RuntimeException('An update is already in progress.');
        }

        $status = $this->status(true);

        if (! $fromCli && ! $status['web_update']) {
            throw new RuntimeException('In-app updates are disabled (FIREWALL_WEB_UPDATE=false). Run: php artisan larafire:update');
        }

        if ($status['dev_install']) {
            throw new RuntimeException('LaraFire is installed from a local path or dev branch. Update it with git instead.');
        }

        if (! $status['available']) {
            throw new RuntimeException($status['error'] ?? 'You already have the latest version (v'.$status['current'].').');
        }

        if (! ($status['compatibility']['applicable'] ?? false)) {
            throw new RuntimeException('v'.$status['latest'].' cannot be installed on this project: '.($status['compatibility']['reason'] ?? 'compatibility check failed').'');
        }

        $id = now()->format('Ymd-His').'-'.Str::lower(Str::random(4));
        $state = [
            'id' => $id,
            'status' => 'running',
            'from' => $status['current'],
            'to' => $status['latest'],
            'by' => $by,
            'cli' => $fromCli,
            'started_at' => now()->toIso8601String(),
            'finished_at' => null,
            'backup_dir' => $this->updatesDir("backup-{$id}"),
            'downloaded' => false,
            'migrated' => false,
            'message' => null,
            'steps' => array_map(fn () => ['status' => 'pending', 'message' => null], self::STEPS),
            'log' => [],
        ];

        $this->saveState($state);
        $this->log("Starting update v{$state['from']} → v{$state['to']}".($by ? " (by {$by})" : ''));

        return $this->state();
    }

    /**
     * Start a web update step in a background CLI process and return immediately.
     *
     * @return array<string, mixed>
     */
    public function dispatchStep(string $step): array
    {
        $state = $this->state();

        if (($state['status'] ?? null) !== 'running') {
            throw new RuntimeException('No update is running.');
        }

        if (! array_key_exists($step, self::STEPS)) {
            throw new RuntimeException("Unknown update step [{$step}].");
        }

        foreach (array_keys(self::STEPS) as $key) {
            if ($key === $step) {
                break;
            }

            if (($state['steps'][$key]['status'] ?? null) !== 'done') {
                throw new RuntimeException("Step [{$key}] must finish before [{$step}].");
            }
        }

        $current = $state['steps'][$step]['status'] ?? 'pending';

        if (in_array($current, ['done', 'running'], true)) {
            return $state;
        }

        $this->setStep($step, 'running');
        $this->spawnWorker($step);

        return $this->state();
    }

    /**
     * Start a restore in a background CLI process and return immediately.
     *
     * @return array<string, mixed>
     */
    public function dispatchRollback(): array
    {
        $state = $this->state();

        if (! in_array($state['status'] ?? null, ['failed', 'running'], true)) {
            throw new RuntimeException('There is no failed update to restore.');
        }

        if (($state['worker'] ?? null) === 'rollback' && ($state['status'] ?? null) === 'running') {
            return $state;
        }

        // A step worker still at work (e.g. Composer installing): restoring now would run two
        // Composer processes on the same vendor/. That worker restores by itself if it fails.
        $stepRunning = collect((array) ($state['steps'] ?? []))->contains(fn ($s) => ($s['status'] ?? null) === 'running');

        if ($stepRunning && $this->isRunning($state)) {
            throw new RuntimeException('An update step is still running. Wait for it to finish, or run php artisan larafire:update --rollback on the server.');
        }

        // Keep status "running" so the browser waits until the restore finishes.
        $this->patchState(['status' => 'running', 'worker' => 'rollback', 'message' => 'Restoring previous version and settings']);
        $this->spawnWorker('rollback');

        return $this->state();
    }

    private function spawnWorker(string $step): void
    {
        $php = $this->phpBinary();
        $artisan = base_path('artisan');
        $log = $this->updatesDir('worker.log');
        File::ensureDirectoryExists(dirname($log));

        $this->patchState(['worker' => $step]);

        try {
            if (PHP_OS_FAMILY === 'Windows') {
                $command = 'cmd /C start /B "" '.escapeshellarg($php).' '.escapeshellarg($artisan)
                    .' larafire:update-run '.escapeshellarg($step)
                    .' >> '.escapeshellarg($log).' 2>&1';
                $handle = @popen($command, 'r');

                if ($handle === false) {
                    throw new RuntimeException('Could not start the update worker.');
                }

                pclose($handle);

                return;
            }

            $command = 'cd '.escapeshellarg(base_path()).' && '.escapeshellarg($php).' '.escapeshellarg($artisan)
                .' larafire:update-run '.escapeshellarg($step)
                .' >> '.escapeshellarg($log).' 2>&1 &';
            exec($command);
        } catch (Throwable $e) {
            if ($step !== 'rollback') {
                $this->setStep($step, 'failed', $e->getMessage());
            } else {
                $this->patchState(['status' => 'failed', 'worker' => null]);
            }
            $this->log('✖ '.$e->getMessage());

            throw new RuntimeException('Could not start the update worker: '.$e->getMessage());
        }
    }

    /**
     * Run one step. Throws nothing: failures are recorded in the state and returned.
     *
     * @return array<string, mixed>
     */
    public function runStep(string $step): array
    {
        $state = $this->state();

        if (($state['status'] ?? null) !== 'running') {
            throw new RuntimeException('No update is running.');
        }

        if (! array_key_exists($step, self::STEPS)) {
            throw new RuntimeException("Unknown update step [{$step}].");
        }

        foreach (array_keys(self::STEPS) as $key) {
            if ($key === $step) {
                break;
            }

            if (($state['steps'][$key]['status'] ?? null) !== 'done') {
                throw new RuntimeException("Step [{$key}] must finish before [{$step}].");
            }
        }

        if (($state['steps'][$step]['status'] ?? null) === 'done') {
            return $state;
        }

        @set_time_limit(0);
        @ignore_user_abort(true);

        if ($step === 'download') {
            $this->preloadForSwap();
        }

        $this->setStep($step, 'running');
        $this->log('▶ '.self::STEPS[$step]);

        try {
            $message = match ($step) {
                'preflight' => $this->preflight(),
                'backup' => $this->backup(),
                'download' => $this->download(),
                'migrate' => $this->migrate(),
                'finalize' => $this->finalize(),
                'verify' => $this->verify(),
            };

            $this->setStep($step, 'done', $message);
            $this->log('✔ '.$message);

            if ($step === array_key_last(self::STEPS)) {
                $this->finish('succeeded', 'LaraFire was updated to v'.$this->state()['to'].'.');
                $this->pruneBackups();
            }
        } catch (Throwable $e) {
            $this->setStep($step, 'failed', $e->getMessage());
            $this->log('✖ '.$e->getMessage());

            // The pre-check runs before anything is touched: stop, there is nothing to restore.
            if ($step === 'preflight') {
                $this->finish('blocked', 'Update not applied — nothing was changed. '.$e->getMessage());
            } else {
                $this->finish('failed', self::STEPS[$step].' failed: '.$e->getMessage(), false);
            }
        }

        return $this->state();
    }

    /**
     * Run $step and every step after it in THIS process, restoring automatically on failure.
     *
     * Used from "download" onwards: once Composer has swapped the package files, the new
     * version may not even contain this updater, so the remaining steps (which only call
     * framework artisan commands) and any restore must run on the code already in memory.
     *
     * @return array<string, mixed>
     */
    public function runFrom(string $step, bool $autoRollback = true): array
    {
        $started = false;

        foreach (array_keys(self::STEPS) as $key) {
            $started = $started || $key === $step;

            if (! $started) {
                continue;
            }

            $state = $this->runStep($key);

            if (($state['status'] ?? null) === 'blocked') {
                return $state;
            }

            if (($state['status'] ?? null) === 'failed') {
                return $autoRollback ? $this->rollback() : $state;
            }
        }

        return $this->state();
    }

    /**
     * Steps whose request must carry on through the end of the update (see runFrom()).
     */
    public static function runsToCompletion(string $step): bool
    {
        return $step === 'download';
    }

    /**
     * Autoload everything the rest of the run needs before Composer replaces the files.
     */
    private function preloadForSwap(): void
    {
        foreach ([
            LarafireVersion::class, LegacyFirewallModule::class, FirewallSetting::class, FirewallRule::class,
            Process::class, PhpExecutableFinder::class, ExecutableFinder::class,
            \Symfony\Component\Process\Exception\ProcessFailedException::class,
            \Symfony\Component\Process\Exception\ProcessTimedOutException::class,
            \Symfony\Component\Process\Pipes\WindowsPipes::class, \Symfony\Component\Process\Pipes\UnixPipes::class,
            \Illuminate\Support\Carbon::class, \Illuminate\Database\Query\Builder::class,
        ] as $class) {
            class_exists($class);
        }

        // Resolve facades/services now so their classes are in memory.
        Cache::getFacadeRoot();
        DB::connection();
        Schema::getFacadeRoot();
        File::getFacadeRoot();
    }

    /**
     * Restore the previous version and settings from the temporary backup.
     *
     * @return array<string, mixed>
     */
    public function rollback(): array
    {
        $state = $this->state();

        if (! in_array($state['status'] ?? null, ['failed', 'running'], true)) {
            throw new RuntimeException('There is no failed update to restore.');
        }

        @set_time_limit(0);
        @ignore_user_abort(true);

        $dir = (string) ($state['backup_dir'] ?? '');
        $problems = [];
        $this->log('↺ Restoring previous version and settings');

        // 1. Undo new migrations while the new code (with their down() methods) is still installed.
        if (! empty($state['migrated']) && ($path = $this->migrationsPath())) {
            try {
                $this->artisan(['migrate:rollback', '--force', '--path='.$path, '--realpath']);
                $this->log('Rolled back the new LaraFire migrations.');
            } catch (Throwable $e) {
                $problems[] = 'migrations: '.$e->getMessage();
            }
        }

        // 2. Put the previous package version back.
        if (! empty($state['downloaded']) && is_file($dir.'/composer.json')) {
            try {
                File::copy($dir.'/composer.json', base_path('composer.json'));
                if (is_file($dir.'/composer.lock')) {
                    File::copy($dir.'/composer.lock', base_path('composer.lock'));
                }
                $this->composerChanging(['install', '--no-interaction', '--no-progress'], 'post-install-cmd');
                $this->log('Reinstalled LaraFire v'.$state['from'].' from the backed-up composer.lock.');
            } catch (Throwable $e) {
                $problems[] = 'package: '.$e->getMessage();
            }
        }

        // 3. Restore settings + rules exactly as they were.
        try {
            $restored = $this->restoreTables($dir);
            if ($restored !== []) {
                $this->log('Restored settings: '.implode(', ', $restored).'.');
            }
            if (is_file($dir.'/firewall.php') && function_exists('config_path')) {
                File::copy($dir.'/firewall.php', config_path('firewall.php'));
                $this->log('Restored config/firewall.php.');
            }
            if (is_file($dir.'/foundation-menu.php') && is_dir(base_path('Modules/Firewall/config'))) {
                File::copy($dir.'/foundation-menu.php', base_path('Modules/Firewall/config/menu.php'));
                $this->log('Restored Modules/Firewall/config/menu.php.');
            }
        } catch (Throwable $e) {
            $problems[] = 'settings: '.$e->getMessage();
        }

        $this->refreshCaches();

        if ($problems === []) {
            $this->finish('rolled_back', 'Update failed — v'.$state['from'].' and your previous settings were restored.');
        } else {
            $this->finish('failed', 'Automatic restore was incomplete ('.implode('; ', $problems).'). Backup kept at '.$dir.'. Run: php artisan larafire:update --rollback');
        }

        return $this->state();
    }

    /* ---------------------------------------------------------------------
     | Steps
     * -------------------------------------------------------------------*/

    private function preflight(): string
    {
        $checks = [];

        $blocked = [];
        foreach (['composer.json', 'composer.lock', 'vendor'] as $file) {
            $path = base_path($file);
            if (file_exists($path) && ! is_writable($path)) {
                $blocked[] = $file === 'vendor' ? 'vendor/' : $file;
            }
        }

        if ($blocked !== []) {
            throw new RuntimeException($this->notWritableMessage($blocked));
        }

        File::ensureDirectoryExists($this->updatesDir());
        if (! is_writable($this->updatesDir())) {
            throw new RuntimeException('storage/app/larafire is not writable.');
        }
        $checks[] = 'files writable';

        $version = trim($this->composer(['--version', '--no-ansi'], 60, false));
        $this->log('Using '.Str::before($version, "\n"));
        $version .= "\n".$this->lastOutput; // the "PHP version …" line goes to stderr
        if (preg_match('/^PHP version .*$/m', $version, $phpLine)) {
            $this->log('Composer runs on '.Str::after($phpLine[0], 'PHP version ').' — website runs on PHP '.PHP_VERSION.' ('.PHP_SAPI.')');
        }
        $checks[] = 'Composer available';

        $this->checkComposerPlatform($version);
        $checks[] = 'PHP extensions present';

        // Is this release applicable to this installation?
        $to = (string) $this->state()['to'];
        $compat = $this->compatibility($to, $this->latest(false, true)['require'] ?? null);
        foreach ($compat['checks'] as $check) {
            $this->log(($check['ok'] ? '  ✓ ' : '  ✗ ').$check['label'].': '.$check['detail']);
        }
        if (! $compat['applicable']) {
            throw new RuntimeException('v'.$to.' is not applicable: '.$compat['reason']);
        }

        // Let Composer resolve the full dependency tree without changing anything.
        $this->log('Asking Composer whether v'.$to.' can be installed (dry run)…');
        $composerJson = is_file(base_path('composer.json')) ? (string) file_get_contents(base_path('composer.json')) : null;
        try {
            try {
                $this->composerInstall($to, true);
            } catch (Throwable $e) {
                // Packages outside LaraFire's dependency tree can hold the tree back, e.g. a locked
                // symfony/serializer that the newer symfony/http-kernel conflicts with (Composer no
                // longer installs the locked, vulnerable http-kernel). Let Composer update those too.
                $extra = $this->blockingPackages($this->lastOutput);

                if ($extra === []) {
                    throw $e;
                }

                $this->log('Composer also has to update '.implode(', ', $extra).' (they conflict with newer versions of packages LaraFire uses). Trying again with them…');
                $this->patchState(['composer_with' => $extra]);
                $this->composerInstall($to, true);
            }
        } catch (Throwable $e) {
            throw new RuntimeException('Composer cannot install v'.$to.' in this project — '.$e->getMessage());
        } finally {
            // A dry run must never change composer.json; put it back if anything did.
            if ($composerJson !== null && file_get_contents(base_path('composer.json')) !== $composerJson) {
                File::put(base_path('composer.json'), $composerJson);
            }
        }
        $checks[] = 'v'.$to.' is compatible';

        DB::connection()->getPdo();
        $checks[] = 'database reachable';

        return 'Ready: '.implode(', ', $checks).'.';
    }

    private function backup(): string
    {
        $state = $this->state();
        $dir = (string) $state['backup_dir'];
        File::ensureDirectoryExists($dir);

        $files = [];
        foreach (['composer.json', 'composer.lock'] as $file) {
            if (is_file(base_path($file))) {
                File::copy(base_path($file), "{$dir}/{$file}");
                $files[] = $file;
            }
        }

        if (function_exists('config_path') && is_file(config_path('firewall.php'))) {
            File::copy(config_path('firewall.php'), "{$dir}/firewall.php");
            $files[] = 'config/firewall.php';
        }

        if (is_file(base_path('Modules/Firewall/config/menu.php')) && LegacyFirewallModule::isBridge()) {
            File::copy(base_path('Modules/Firewall/config/menu.php'), "{$dir}/foundation-menu.php");
            $files[] = 'Modules/Firewall/config/menu.php';
        }

        $tables = [];
        foreach (self::BACKUP_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $rows = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
            File::put("{$dir}/{$table}.json", json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $tables[$table] = count($rows);
        }

        File::put("{$dir}/manifest.json", json_encode([
            'id' => $state['id'], 'from' => $state['from'], 'to' => $state['to'],
            'created_at' => now()->toIso8601String(), 'files' => $files, 'tables' => $tables,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $summary = collect($tables)->map(fn ($n, $t) => "{$t} ({$n} rows)")->values()->all();
        $this->log('Backup saved to '.$this->relative($dir));

        return 'Backed up '.implode(', ', array_merge($summary, $files)).'.';
    }

    private function download(): string
    {
        $to = (string) $this->state()['to'];

        // Load what this request still needs before Composer swaps the package files.
        class_exists(LarafireVersion::class);

        $this->patchState(['downloaded' => true]);
        $this->composerInstall($to, false);

        $installed = LarafireVersion::installedOnDisk();

        if ($installed === null || version_compare($installed, $to, '<')) {
            throw new RuntimeException('Composer finished but v'.$to.' is not installed (found '.($installed ?? 'nothing').').');
        }

        return "Installed LaraFire v{$installed}.";
    }

    private function migrate(): string
    {
        $path = $this->migrationsPath();

        if ($path === null || ! is_dir($path)) {
            return 'No LaraFire migrations to run.';
        }

        $before = $this->migrationCount();
        $this->artisan(['migrate', '--force', '--path='.$path, '--realpath']);
        $ran = $this->migrationCount() - $before;

        if ($ran > 0) {
            $this->patchState(['migrated' => true]);
        }

        return $ran > 0 ? "Ran {$ran} new migration(s)." : 'Database already up to date.';
    }

    private function finalize(): string
    {
        // Before caches are rebuilt: older installs put the Firewall parent where Foundation 3.x never looks.
        $sidebarFixed = false;
        if (LegacyFirewallModule::isBridge() && is_file(config_path('sidebar.php'))) {
            try {
                $sidebarFixed = app(\Larafire\Support\FoundationBridgeInstaller::class)->ensureSidebarGroup() === true;
            } catch (Throwable $e) {
                $this->log('Sidebar check warning: '.$e->getMessage());
            }
        }

        $done = $this->refreshCaches();

        if ($sidebarFixed) {
            $done[] = 'Firewall sidebar group fixed';
        }

        // Foundation hosts keep a copy of the sidebar menu; refresh it like larafire:install does
        // so new pages (e.g. Manual) appear after an update.
        $hostMenu = base_path('Modules/Firewall/config/menu.php');
        $stubMenu = ($path = LarafireVersion::installPath()) ? $path.'/stubs/foundation/config/menu.php' : null;
        // Only LaraFire's own bridge: a full (legacy) Firewall module keeps its own menu.
        if ($stubMenu && is_file($hostMenu) && is_file($stubMenu) && LegacyFirewallModule::isBridge()) {
            File::copy($stubMenu, $hostMenu);
            $done[] = 'Foundation menu refreshed';
        }

        // Bridge modules carry a copy of the permission list for host permission seeders.
        $hostPermissions = base_path('Modules/Firewall/config/permissions.php');
        $packagePermissions = ($path = LarafireVersion::installPath()) ? $path.'/config/permissions.php' : null;
        if ($packagePermissions && is_file($hostPermissions) && is_file($packagePermissions) && LegacyFirewallModule::isBridge()) {
            File::copy($packagePermissions, $hostPermissions);
            $done[] = 'module permissions refreshed';

            // The host's Roles & Permissions screen reads the database, not that file.
            $seeder = 'Modules\\RolePermission\\Database\\Seeders\\RolePermissionPermissionsSeeder';
            if (class_exists($seeder)) {
                try {
                    $this->artisan(['db:seed', '--class='.$seeder, '--force'], 300, false);
                    $done[] = 'permissions seeded';
                } catch (Throwable $e) {
                    $this->log('Permission seeder warning: '.$e->getMessage());
                }
            }
        }

        if (is_file(public_path('vendor/larafire/echarts.min.js'))) {
            $this->artisan(['vendor:publish', '--tag=larafire-assets', '--force']);
            $done[] = 'published assets refreshed';
        }

        return ucfirst(implode(', ', $done)).'.';
    }

    private function verify(): string
    {
        $to = (string) $this->state()['to'];
        $installed = LarafireVersion::installedOnDisk();

        if ($installed === null || version_compare($installed, $to, '<')) {
            throw new RuntimeException('Expected v'.$to.', found '.($installed ?? 'nothing').'.');
        }

        // Boot the app with the new code in a fresh process.
        $this->artisan(['list', '--raw'], 120, false);

        foreach (self::BACKUP_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Table {$table} is missing after the update.");
            }
        }

        return "LaraFire v{$installed} boots correctly and your settings are in place.";
    }

    /* ---------------------------------------------------------------------
     | Helpers
     * -------------------------------------------------------------------*/

    /**
     * @return list<string>
     */
    private function refreshCaches(): array
    {
        $done = [];

        foreach (['firewall.settings', 'firewall.rules.enabled', self::CACHE_KEY] as $key) {
            Cache::forget($key);
        }
        FirewallSetting::forgetCache();
        FirewallRule::forgetCache();

        $wasConfigCached = app()->configurationIsCached();
        $wereRoutesCached = app()->routesAreCached();

        try {
            $this->artisan(['view:clear'], 120, false);
            $done[] = 'views cleared';

            if ($wasConfigCached) {
                $this->artisan(['config:cache'], 120, false);
                $done[] = 'config re-cached';
            }

            if ($wereRoutesCached) {
                $this->artisan(['route:cache'], 120, false);
                $done[] = 'routes re-cached';
            }
        } catch (Throwable $e) {
            $this->log('Cache refresh warning: '.$e->getMessage());
        }


        return $done === [] ? ['caches refreshed'] : $done;
    }

    /**
     * @return list<string>
     */
    private function restoreTables(string $dir): array
    {
        $restored = [];

        foreach (self::BACKUP_TABLES as $table) {
            $file = "{$dir}/{$table}.json";

            if (! is_file($file) || ! Schema::hasTable($table)) {
                continue;
            }

            $rows = json_decode((string) file_get_contents($file), true);
            if (! is_array($rows)) {
                throw new RuntimeException("Backup file {$table}.json is unreadable.");
            }

            $columns = Schema::getColumnListing($table);

            DB::transaction(function () use ($table, $rows, $columns): void {
                DB::table($table)->delete();

                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table($table)->insert(array_map(
                        fn (array $row): array => array_intersect_key($row, array_flip($columns)),
                        $chunk
                    ));
                }
            });

            $restored[] = "{$table} (".count($rows).' rows)';
        }

        return $restored;
    }

    private function migrationsPath(): ?string
    {
        $base = LarafireVersion::installPath();

        return $base ? $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations' : null;
    }

    private function migrationCount(): int
    {
        try {
            return DB::table(config('database.migrations.table', config('database.migrations', 'migrations')))->count();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param  list<string>  $args
     */
    /**
     * composer require LaraFire with its dependencies; when the check found packages outside that
     * tree that must move too ("composer_with"), set the constraint first and update them together.
     */
    private function composerInstall(string $to, bool $dryRun): void
    {
        $constraint = LarafireVersion::PACKAGE.':'.$this->constraintFor($to);
        $flags = array_merge(['--with-all-dependencies', '--no-interaction', '--no-progress', '--no-ansi'], $dryRun ? ['--dry-run'] : []);
        $extra = array_values(array_filter((array) ($this->state()['composer_with'] ?? []), 'is_string'));

        if ($extra === []) {
            $dryRun
                ? $this->composer(array_merge(['require', $constraint], $flags), null, false)
                : $this->composerChanging(array_merge(['require', $constraint], $flags), 'post-update-cmd');

            return;
        }

        // A dry run changes composer.json here; the caller puts it back.
        $this->composer(['require', $constraint, '--no-update', '--no-interaction', '--no-ansi'], null, false);
        $dryRun
            ? $this->composer(array_merge(['update', LarafireVersion::PACKAGE], $extra, $flags), null, false)
            : $this->composerChanging(array_merge(['update', LarafireVersion::PACKAGE], $extra, $flags), 'post-update-cmd');
    }

    /**
     * A Composer run that installs packages. On Windows, Laravel's package discovery (run by
     * Composer's scripts after the packages are in place) can fail with "rename(...packages.php):
     * Access is denied" while another PHP process (a page request, the progress poll) has the
     * file open for a moment. The packages are installed by then: run the scripts again, after
     * short waits, instead of failing the update or the restore.
     *
     * @param  list<string>  $args
     */
    private function composerChanging(array $args, string $afterEvent): void
    {
        try {
            $this->composer($args);

            return;
        } catch (RuntimeException $exception) {
            if (! self::lockedCacheFile($this->lastOutput.' '.$exception->getMessage())) {
                throw $exception;
            }

            $this->log('Windows kept a file in bootstrap/cache busy. The packages are installed; running package discovery again…');

            for ($attempt = 1; $attempt <= 8; $attempt++) {
                usleep(min(400_000 * $attempt, 2_000_000));

                try {
                    foreach (['post-autoload-dump', $afterEvent] as $event) {
                        // Only the scripts this app defines; run-script fails for the others.
                        if ($this->definesScript($event)) {
                            $this->composer(['run-script', $event, '--no-interaction', '--no-ansi']);
                        }
                    }
                    $this->log('Package discovery finished (attempt '.$attempt.').');

                    // The failed renames leave their temporary files (pacXXXX.tmp) behind.
                    foreach (glob(base_path('bootstrap/cache/*.tmp')) ?: [] as $leftover) {
                        @unlink($leftover);
                    }

                    return;
                } catch (RuntimeException $retry) {
                    if (! self::lockedCacheFile($this->lastOutput.' '.$retry->getMessage())) {
                        throw $retry;
                    }
                }
            }

            throw new RuntimeException($exception->getMessage().' Another program keeps bootstrap/cache busy (often antivirus or the site being open in many tabs). Close other tabs and run php artisan package:discover, or update from the terminal: php artisan larafire:update.');
        }
    }

    /**
     * Which files the PHP user cannot write, who that user and the owner are, and the two ways out:
     * update from the terminal as the owner, or let the PHP user write those files.
     *
     * @param  list<string>  $blocked
     */
    private function notWritableMessage(array $blocked): string
    {
        $who = self::processUser();
        $owner = self::fileOwner(base_path(rtrim($blocked[0], '/')));
        $list = implode(', ', $blocked);

        $message = $list.(count($blocked) > 1 ? ' are' : ' is').' not writable by the user the website runs as'
            .($who !== null ? ' ('.$who.')' : '')
            .($owner !== null && $owner !== $who ? '; '.(count($blocked) > 1 ? 'they belong' : 'it belongs').' to '.$owner : '').'. ';

        if (PHP_OS_FAMILY === 'Windows') {
            return $message.'Update from a terminal in the app folder instead: php artisan larafire:update. '
                .'Or give '.($who ?? 'the user PHP runs as').' write access to '.$list.' (file Properties → Security), and make sure they are not read-only.';
        }

        $paths = implode(' ', array_map(static fn (string $file): string => rtrim($file, '/'), $blocked));

        return $message.'Update over SSH as '.($owner ?? 'the owner of these files').' instead: php artisan larafire:update. '
            .'Or let '.($who ?? 'the web server user').' write them: sudo chown -R '.($who ?? 'www-data').' '.$paths
            .($owner !== null && $who !== null ? ' (or add '.$who.' to the group of '.$owner.' and run chmod -R g+w '.$paths.')' : '').'.';
    }

    private static function processUser(): ?string
    {
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $info = @posix_getpwuid(posix_geteuid());
            if (is_array($info) && ($info['name'] ?? '') !== '') {
                return $info['name'];
            }
        }

        $name = get_current_user();
        $env = getenv('USERNAME') ?: getenv('USER');

        return is_string($env) && $env !== '' ? $env : ($name !== '' ? $name : null);
    }

    private static function fileOwner(string $path): ?string
    {
        $uid = @fileowner($path);
        if ($uid === false || PHP_OS_FAMILY === 'Windows') {
            return null;
        }

        if (function_exists('posix_getpwuid')) {
            $info = @posix_getpwuid($uid);
            if (is_array($info) && ($info['name'] ?? '') !== '') {
                return $info['name'];
            }
        }

        return 'uid '.$uid;
    }

    private function definesScript(string $event): bool
    {
        $json = json_decode((string) @file_get_contents(base_path('composer.json')), true);

        return is_array($json) && ! empty($json['scripts'][$event]);
    }

    /**
     * Windows refusing to replace a file in bootstrap/cache (packages.php, services.php, …).
     */
    public static function lockedCacheFile(string $output): bool
    {
        return (bool) preg_match('~rename\([^)]*bootstrap[\\\\/]cache[^)]*\):\s*(Access is denied|Permission denied)~i', $output);
    }

    /**
     * Installed packages that newer dependencies "conflict with" in Composer's problem report.
     *
     * @return list<string>
     */
    private function blockingPackages(string $output): array
    {
        if (preg_match_all('~\bconflicts?\s+with\s+([a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*)~i', $output, $matches) < 1) {
            return [];
        }

        $names = array_unique(array_map('strtolower', $matches[1]));

        return array_values(array_filter($names, static fn (string $name): bool => $name !== LarafireVersion::PACKAGE
            && ! str_starts_with($name, 'ext-') && ! str_starts_with($name, 'lib-')));
    }

    private function composer(array $args, ?int $timeout = null, bool $stream = true): string
    {
        return $this->run(array_merge($this->composerCommand(), $args), $timeout, $stream);
    }

    /**
     * @param  list<string>  $args
     */
    private function artisan(array $args, ?int $timeout = null, bool $stream = true): string
    {
        return $this->run(array_merge([$this->phpBinary(), base_path('artisan')], $args, ['--no-interaction']), $timeout ?? 600, $stream);
    }

    /**
     * @param  list<string>  $command
     */
    private string $lastOutput = '';

    private function run(array $command, ?int $timeout = null, bool $stream = true): string
    {
        $env = [
            'COMPOSER_NO_INTERACTION' => '1',
            'COMPOSER_MEMORY_LIMIT' => '-1',
        ];

        // Web servers usually run without HOME; Composer needs somewhere to keep its cache.
        if (! getenv('COMPOSER_HOME') && ! getenv('HOME') && ! getenv('APPDATA')) {
            $env['COMPOSER_HOME'] = $this->updatesDir('composer-home');
            File::ensureDirectoryExists($env['COMPOSER_HOME']);
        }

        $process = new Process($command, base_path(), $env, null, (float) ($timeout ?? config('firewall.updates.timeout', 900)));
        $buffer = '';
        $lastFlush = 0.0;

        $process->run(function (string $type, string $chunk) use (&$buffer, &$lastFlush, $stream): void {
            $buffer .= $chunk;

            if ($stream && microtime(true) - $lastFlush > 0.5) {
                $this->flushLines($buffer);
                $lastFlush = microtime(true);
            }
        });

        if ($stream) {
            $this->flushLines($buffer, true);
        }

        $this->lastOutput = $process->getErrorOutput()."\n".$process->getOutput();

        if (! $process->isSuccessful()) {
            // Full output is already in the log; keep the error message to the last few lines.
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $process->getErrorOutput()."\n".$process->getOutput()) ?: [])));
            $tail = implode(' ', array_slice($lines, -3));

            throw new RuntimeException(Str::limit(
                'Exit code '.$process->getExitCode().($tail !== '' ? ': '.$tail : ''),
                300
            ));
        }

        return $process->getOutput();
    }

    private function flushLines(string &$buffer, bool $all = false): void
    {
        $lines = preg_split('/\r\n|\r|\n/', $buffer) ?: [];
        $buffer = $all ? '' : (string) array_pop($lines);

        foreach ($lines as $line) {
            $line = trim(preg_replace('/\e\[[\d;]*m/', '', $line) ?? $line);
            if ($line !== '') {
                $this->log('  '.$line);
            }
        }
    }

    /**
     * Composer invocation for this host (also used by larafire:uninstall).
     *
     * @return list<string>
     */
    public function composerCommand(): array
    {
        $configured = trim((string) config('firewall.updates.composer', ''));

        if ($configured !== '') {
            return $this->viaPhar($configured);
        }

        if (is_file(base_path('composer.phar'))) {
            return [$this->phpBinary(), base_path('composer.phar')];
        }

        $found = (new ExecutableFinder)->find('composer', null, ['/usr/local/bin', '/usr/bin', '/opt/homebrew/bin']);

        if ($found === null) {
            throw new RuntimeException('Composer was not found. Set FIREWALL_COMPOSER to its path, or run: php artisan larafire:update');
        }

        return $this->viaPhar($found);
    }

    /**
     * Run composer.phar directly with PHP when possible. Windows .bat/.cmd wrappers go
     * through cmd.exe, which mangles arguments containing ^ (e.g. "^1.0.9" → "^^1.0.9").
     *
     * @return list<string>
     */
    private function viaPhar(string $command): array
    {
        $lower = strtolower($command);

        if (str_ends_with($lower, '.phar')) {
            return [$this->phpBinary(), $command];
        }

        if (str_ends_with($lower, '.bat') || str_ends_with($lower, '.cmd')) {
            $phar = dirname($command).DIRECTORY_SEPARATOR.'composer.phar';

            if (is_file($phar)) {
                return [$this->phpBinary(), $phar];
            }
        }

        return [$command];
    }

    /**
     * Caret constraint (^1.0.9), or its cmd-safe equivalent "1.0.9 - 1" when Composer must
     * run through a Windows batch wrapper.
     */
    private function constraintFor(string $version): string
    {
        $command = $this->composerCommand();
        $viaBatch = preg_match('/\.(bat|cmd)$/i', (string) end($command)) === 1 && count($command) === 1;
        $major = (int) explode('.', $version)[0];

        return $viaBatch && $major > 0 ? "{$version} - {$major}" : '^'.$version;
    }

    private ?string $resolvedPhp = null;

    private function phpBinary(): string
    {
        $configured = trim((string) config('firewall.updates.php', ''));

        if ($configured !== '') {
            return $configured;
        }

        return $this->resolvedPhp ??= $this->detectPhpBinary();
    }

    /**
     * The PHP CLI that matches the PHP serving this request.
     *
     * Under a web server PHP_BINARY is php-cgi / php-fpm, and Symfony's PhpExecutableFinder
     * then takes the first `php` it meets — on Windows it even checks C:\xampp\php first —
     * which can be another PHP version without this site's extensions (e.g. ext-gd), so
     * Composer refuses the update. Prefer the CLI next to the running binary, then one of
     * the same major.minor version, then whatever the finder returns.
     */
    private function detectPhpBinary(): string
    {
        if (PHP_BINARY !== '' && in_array(PHP_SAPI, ['cli', 'cli-server', 'phpdbg'], true)) {
            return PHP_BINARY;
        }

        $windows = DIRECTORY_SEPARATOR === '\\';
        $wanted = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $candidates = [];

        if (PHP_BINARY !== '') {
            $candidates[] = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.($windows ? 'php.exe' : 'php');

            if (! $windows) {
                $candidates[] = dirname(PHP_BINARY).'/php'.$wanted;
            }
        }

        if (! $windows) {
            foreach (array_unique([PHP_BINDIR, '/usr/bin', '/usr/local/bin', '/opt/homebrew/bin']) as $dir) {
                $candidates[] = $dir.'/php'.$wanted;
                $candidates[] = $dir.'/php';
            }
        } else {
            $candidates[] = PHP_BINDIR.'\\php.exe';
        }

        $found = (new PhpExecutableFinder)->find(false);
        if ($found !== false && ! str_contains(strtolower(basename($found)), 'fpm')) {
            $candidates[] = $found;
        }

        $fallback = null;

        foreach (array_unique($candidates) as $candidate) {
            if (! @is_file($candidate) || str_contains(strtolower(basename($candidate)), 'fpm') || str_contains(strtolower(basename($candidate)), 'cgi')) {
                continue;
            }

            if ($this->cliVersion($candidate) === $wanted) {
                return $candidate;
            }

            $fallback ??= $candidate;
        }

        if ($fallback !== null) {
            return $fallback;
        }

        throw new RuntimeException('PHP CLI binary not found. Set FIREWALL_PHP_BINARY (e.g. /usr/bin/php).');
    }

    /** major.minor of a PHP CLI binary, or null when it does not run. */
    private function cliVersion(string $binary): ?string
    {
        try {
            $process = new Process([$binary, '-r', 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;'], null, null, null, 15);
            $process->run();

            return $process->isSuccessful() ? trim($process->getOutput()) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Fail early, with a clear fix, when the PHP that Composer runs on lacks what this
     * project already needs (the website's PHP has it — they are different installs).
     */
    private function checkComposerPlatform(string $composerVersion): void
    {
        try {
            $this->composer(['check-platform-reqs', '--no-ansi', '--no-interaction'], 120, false);

            return;
        } catch (Throwable $e) {
            $report = $e->getMessage();
        }

        $output = $this->lastOutput;
        $missing = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            if (preg_match('/^\s*((?:ext|lib)-[\w.-]+|php(?:-64bit)?)\s.*\b(missing|failed)\s*$/i', $line, $m)) {
                $missing[] = $m[1];
            }
        }

        if ($missing === []) {
            // Not a platform problem we can name; let the dry run report it.
            $this->log('  ! composer check-platform-reqs: '.$report);

            return;
        }

        $composerPhp = preg_match('/PHP version ([\d.]+)\s*\(([^)]+)\)/', $composerVersion, $m)
            ? 'PHP '.$m[1].' ('.$m[2].')'
            : 'the PHP Composer runs on';
        $needs = array_values(array_unique(array_filter($missing, fn (string $req): bool => ! str_starts_with(strtolower($req), 'php'))));
        $tooOld = count($needs) < count(array_unique($missing));
        $problem = trim(($needs !== [] ? 'is missing '.implode(', ', $needs) : '').($needs !== [] && $tooOld ? ' and ' : '').($tooOld ? 'is too old' : ''));

        $suggest = PHP_BINARY !== '' && is_file($cli = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.(DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php'))
            ? $cli
            : 'the php CLI of PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;

        throw new RuntimeException(
            'Composer is running on '.$composerPhp.', which '.$problem.' for this site (the website runs on PHP '.PHP_VERSION.'). '
            .'Set FIREWALL_PHP_BINARY='.$suggest.' in .env, or run php artisan larafire:update in a terminal.'
        );
    }

    private function pruneBackups(): void
    {
        $keep = max(1, (int) config('firewall.updates.keep_backups', 3));
        $dirs = collect(File::directories($this->updatesDir()))
            ->filter(fn (string $d) => str_starts_with(basename($d), 'backup-'))
            ->sort()
            ->values();

        foreach ($dirs->slice(0, max(0, $dirs->count() - $keep)) as $old) {
            File::deleteDirectory($old);
        }
    }

    /* ---------------------------------------------------------------------
     | State
     * -------------------------------------------------------------------*/

    /**
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $path = $this->statePath();

        if (! is_file($path)) {
            return ['status' => 'idle', 'steps' => [], 'log' => []];
        }

        $state = json_decode((string) file_get_contents($path), true);

        if (! is_array($state) || $this->isObsolete($state)) {
            return ['status' => 'idle', 'steps' => [], 'log' => []];
        }

        return $state;
    }

    /**
     * A failed or interrupted update whose versions no longer match what is installed: LaraFire
     * was updated another way since (e.g. composer update), so there is nothing to resume or
     * restore — "restoring" it would downgrade the package.
     *
     * @param  array<string, mixed>  $state
     */
    private function isObsolete(array $state): bool
    {
        if (! in_array($state['status'] ?? null, ['failed', 'running'], true) || $this->isRunning($state)) {
            return false;
        }

        $from = (string) ($state['from'] ?? '');
        $to = (string) ($state['to'] ?? '');

        if ($from === '' || $to === '') {
            return false;
        }

        try {
            $current = LarafireVersion::current();
        } catch (\Throwable) {
            return false;
        }

        return ! in_array(ltrim($current, 'v'), [ltrim($from, 'v'), ltrim($to, 'v')], true);
    }

    /**
     * Public view of the state for the UI (labels included, log trimmed).
     *
     * @return array<string, mixed>
     */
    public function progress(): array
    {
        $state = $this->state();
        $steps = [];

        foreach (self::STEPS as $key => $label) {
            $steps[] = ['key' => $key, 'label' => larafire_t($label)] + ($state['steps'][$key] ?? ['status' => 'pending', 'message' => null]);
        }

        $done = count(array_filter($steps, fn ($s) => $s['status'] === 'done'));

        return [
            'id' => $state['id'] ?? null,
            'status' => $state['status'] ?? 'idle',
            'from' => $state['from'] ?? null,
            'to' => $state['to'] ?? null,
            'message' => $state['message'] ?? null,
            'percent' => (int) round($done / count(self::STEPS) * 100),
            'steps' => $steps,
            'log' => array_slice((array) ($state['log'] ?? []), -120),
            'started_at' => $state['started_at'] ?? null,
            'finished_at' => $state['finished_at'] ?? null,
        ];
    }

    public function isRunning(?array $state = null): bool
    {
        $state ??= $this->state();

        if (($state['status'] ?? null) !== 'running') {
            return false;
        }

        $started = strtotime((string) ($state['started_at'] ?? '')) ?: 0;

        return time() - $started < self::STALE_LOCK_SECONDS;
    }

    public function dismiss(): void
    {
        if (! $this->isRunning() && ($this->state()['status'] ?? null) !== 'failed') {
            File::delete($this->statePath());
        }
    }

    private function setStep(string $step, string $status, ?string $message = null): void
    {
        $state = $this->state();
        $state['steps'][$step] = ['status' => $status, 'message' => $message];
        $this->saveState($state);
    }

    private function finish(string $status, string $message, bool $final = true): void
    {
        $state = $this->state();
        $state['status'] = $status;
        $state['message'] = $message;
        $state['finished_at'] = $final || $status !== 'failed' ? now()->toIso8601String() : null;
        $this->saveState($state);
        $this->log($message);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function patchState(array $values): void
    {
        $this->saveState(array_merge($this->state(), $values));
    }

    private function log(string $line): void
    {
        $state = $this->state();
        $state['log'][] = '['.now()->format('H:i:s').'] '.$line;
        $state['log'] = array_slice($state['log'], -400);
        $this->saveState($state);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function saveState(array $state): void
    {
        File::ensureDirectoryExists($this->updatesDir());
        File::put($this->statePath(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);
    }

    private function statePath(): string
    {
        return $this->updatesDir('state.json');
    }

    private function updatesDir(string $child = ''): string
    {
        $dir = storage_path('app'.DIRECTORY_SEPARATOR.'larafire'.DIRECTORY_SEPARATOR.'updates');

        return $child === '' ? $dir : $dir.DIRECTORY_SEPARATOR.$child;
    }

    private function relative(string $path): string
    {
        return ltrim(Str::after(str_replace('\\', '/', $path), str_replace('\\', '/', base_path())), '/');
    }
}
