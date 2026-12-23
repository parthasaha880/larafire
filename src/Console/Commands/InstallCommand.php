<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Larafire\Enums\FrontendStack;
use Larafire\Enums\RuntimeFlavor;
use Larafire\Support\EnvEditor;
use Larafire\Support\FirewallAccess;
use Larafire\Support\FoundationBridgeInstaller;
use Larafire\Support\FoundationDetector;
use Larafire\Support\FrontendDetector;
use Larafire\Support\Languages;
use Larafire\Support\LegacyFirewallModule;
use Larafire\Models\FirewallSetting;
use Larafire\Support\ProtectionProfiles;
use Larafire\Support\RuntimeDetector;
use Illuminate\Support\Facades\Route;

class InstallCommand extends Command
{
    use Concerns\BuildsAssets;

    protected $signature = 'larafire:install
                            {--custom : Ask for runtime, frontend and languages instead of using Auto defaults}
                            {--mode= : auto (default, no questions) | custom (same as --custom)}
                            {--flavor= : auto|laravel|go|rust}
                            {--frontend= : auto|blade|vue|react|api}
                            {--locales= : Admin language(s), first is the default, e.g. bn or ar,en (default: en)}
                            {--no-migrate : Skip running migrations}
                            {--skip-foundation : Skip Foundation module bridge even if detected}
                            {--ui= : Admin UI layout: auto (default: host layout when it is Bootstrap) | host | standalone}
                            {--permissions : Spatie apps: create the Firewall permissions (then give them to a role)}
                            {--gui : GUI mode only: manage LaraFire in the admin pages, management commands off}
                            {--cli : CLI mode only: manage LaraFire with artisan commands, admin pages off}
                            {--force : Overwrite published assets / Foundation stubs}';

    protected $description = 'Install Larafire (runtime + frontend + Foundation bridge when present)';

    public function handle(
        RuntimeDetector $detector,
        FrontendDetector $frontends,
        FoundationDetector $foundation,
        FoundationBridgeInstaller $bridge,
        EnvEditor $env,
    ): int {
        $this->components->info('Larafire installer');

        if ($this->option('gui') && $this->option('cli')) {
            $this->components->error('Choose --gui or --cli, or neither for both modes (the default).');

            return self::INVALID;
        }

        // Management modes: both by default, or one with --gui / --cli.
        $modes = ['gui' => ! $this->option('cli'), 'cli' => ! $this->option('gui')];

        try {
            $mode = $this->resolveMode();
            $custom = $mode === 'custom';

            // Auto: recommended defaults, no questions. Explicit --flavor/--frontend/--locales still win.
            $flavor = $this->resolveFlavor($custom);
            $frontend = $this->resolveFrontend($custom);
            $locales = $this->resolveLocales($custom);
        } catch (\InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line('');
        $fromOptions = array_filter([$this->option('flavor'), $this->option('frontend'), $this->option('locales')]) !== [];
        $this->components->twoColumnDetail('Setup', match (true) {
            $custom => 'Custom',
            $fromOptions => 'Command-line options (others use defaults)',
            default => 'Auto (recommended defaults)',
        });
        $this->components->twoColumnDetail('Runtime', $flavor->label());
        $this->components->twoColumnDetail('About', $flavor->description());

        if ($flavor === RuntimeFlavor::Auto) {
            $resolved = $detector->resolve(RuntimeFlavor::Auto);
            $this->components->twoColumnDetail('Auto-detected engine', $resolved->label());
            $effective = $resolved;
        } else {
            $effective = $flavor;
        }

        $this->components->twoColumnDetail('Frontend', $frontend->label());
        $this->components->twoColumnDetail('Frontend about', $frontend->description());

        if ($frontend === FrontendStack::Auto) {
            $resolvedFrontend = $frontends->resolve(FrontendStack::Auto);
            $this->components->twoColumnDetail('Auto-detected frontend', $resolvedFrontend->label());
            $effectiveFrontend = $resolvedFrontend;
        } else {
            $effectiveFrontend = $frontend;
        }

        $defaultLocale = $locales[0] ?? 'en';
        $this->components->twoColumnDetail('Languages', implode(', ', $locales).' (default: '.$defaultLocale.')');

        $foundationPresent = $foundation->present();
        $this->components->twoColumnDetail(
            'mrjthedifferent/laravel-foundation',
            $foundationPresent ? 'detected' : 'not present'
        );

        $legacy = $this->replaceLegacyModule();

        if ($legacy === false) {
            return self::FAILURE;
        }

        $uiLayout = $this->resolveUiLayout($foundationPresent, $custom);

        $this->publishAssets($custom);

        if (! $this->option('no-migrate')) {
            $this->components->task('Running migrations', function (): void {
                Artisan::call('migrate', ['--force' => true], $this->output);
            });
        }

        $written = $env->set('FIREWALL_RUNTIME', $flavor->value);
        $env->set('FIREWALL_RUNTIME_ENGINE', $effective->engine()->value);
        $env->set('FIREWALL_FRONTEND', $frontend->value);
        $env->set('FIREWALL_LOCALES', implode(',', $locales));
        $env->set('FIREWALL_LOCALE', $defaultLocale);
        $env->set('FIREWALL_NATIVE_DIGITS', in_array('bn', $locales, true) ? 'true' : 'false');
        $env->set('FIREWALL_UI_LAYOUT', $uiLayout);
        $env->set('FIREWALL_GUI', $modes['gui'] ? 'true' : 'false');
        $env->set('FIREWALL_CLI', $modes['cli'] ? 'true' : 'false');

        if ($effectiveFrontend->isSpa()) {
            $env->set('FIREWALL_JSON_BLOCK', 'true');
        }

        if ($written) {
            $this->components->info('Updated .env (runtime + frontend + languages + UI layout).');
        } else {
            $this->components->warn('Could not write .env — set FIREWALL_RUNTIME / FIREWALL_FRONTEND / FIREWALL_LOCALES / FIREWALL_UI_LAYOUT manually.');
        }

        config([
            'firewall.runtime.flavor' => $flavor->value,
            'firewall.runtime.engine' => $effective->engine()->value,
            'firewall.frontend.stack' => $effectiveFrontend->value,
            'firewall.frontend.json_block_responses' => $effectiveFrontend->isSpa() || (bool) config('firewall.frontend.json_block_responses', true),
            'firewall.languages.available' => $locales,
            'firewall.languages.default' => $defaultLocale,
            'firewall.languages.native_digits' => in_array('bn', $locales, true),
            'firewall.ui.layout' => $uiLayout,
            'firewall.modes.gui' => $modes['gui'],
            'firewall.modes.cli' => $modes['cli'],
        ]);

        $this->saveModes($modes);

        $this->prepareRuntime($effective, $detector);

        $foundationResult = null;

        $modulesBridge = false;

        if ($foundationPresent && ! $this->option('skip-foundation')) {
            $foundationResult = $this->installFoundationBridge($bridge);
        } elseif ($foundation->modulesPackagePresent() && ! $this->option('skip-foundation')) {
            $modulesBridge = $this->installModulesBridge($bridge);
        }

        if ($legacy !== null) {
            $this->keepLegacyBehaviour();
        }

        if ($this->option('permissions') && ! $foundationPresent) {
            $this->createSpatiePermissions();
        }

        FirewallAccess::forgetPermissionsCache();
        $this->checkDuplicateRouteNames();

        // CLI mode only: no admin pages, so nothing to add to a menu.
        if (! $foundationPresent && ! $modulesBridge && $modes['gui']) {
            $this->offerStarterKitMenu();
        }

        $this->printNextSteps($effective, $effectiveFrontend, $foundationPresent, $foundationResult);
        $this->printModes($modes);

        $this->components->success(
            'Larafire installed ('.$effective->label().' · '.$effectiveFrontend->label()
            .($foundationPresent ? ' · Foundation bridge' : ($modulesBridge ? ' · Modules/Firewall menu' : '')).').'
        );

        return self::SUCCESS;
    }

    /**
     * @return array{module: bool, statuses: bool, sidebar: bool|string, path: string}
     */
    private function installFoundationBridge(FoundationBridgeInstaller $bridge): array
    {
        $this->newLine();
        $this->components->info('Foundation host detected — installing thin Modules/Firewall bridge');

        $result = $bridge->install(force: (bool) $this->option('force'));

        if ($result['legacy'] ?? false) {
            $this->components->warn('Modules/Firewall is still the old full module, so the bridge was not installed. '
                .'Close programs using that folder and run php artisan larafire:install again.');

            return $result;
        }

        $this->components->twoColumnDetail(
            'Modules/Firewall',
            $result['module'] ? 'created from stubs' : 'refreshed menu + permissions'
        );
        $this->components->twoColumnDetail(
            'modules_statuses.json',
            $result['statuses'] ? 'Firewall enabled' : 'Firewall already enabled'
        );

        if ($result['sidebar'] === true) {
            $this->components->twoColumnDetail('config/sidebar.php', 'firewall group added');
        } elseif ($result['sidebar'] === false) {
            $this->components->twoColumnDetail('config/sidebar.php', 'firewall group already present');
        } elseif ($result['sidebar'] === 'missing') {
            $this->components->warn('config/sidebar.php not found — add a firewall parent group manually.');
        } else {
            $this->components->warn('Could not auto-patch config/sidebar.php — add this inside its \'groups\' array:');
            $this->line("  'firewall' => ['label' => 'Firewall', 'icon' => 'ph ph-shield-warning'],");
        }

        // --no-scripts: host post-autoload hooks (e.g. obsolete Super Admin patches) must not abort install.
        $dumpOk = true;
        $this->components->task('composer dump-autoload --no-scripts', function () use (&$dumpOk): void {
            if (! function_exists('passthru')) {
                $dumpOk = false;

                return;
            }

            passthru('composer dump-autoload -o --no-scripts', $code);
            $dumpOk = $code === 0;
        });

        if (! $dumpOk) {
            $this->components->warn('composer dump-autoload failed — run manually: composer dump-autoload -o --no-scripts');
        }

        // Caches first, then seed in a fresh process: this one booted before Firewall was enabled
        // in modules_statuses.json, so its seeder would skip the module and seed nothing.
        $this->clearCaches();
        $this->seedModulePermissions(freshProcess: true);
        $this->reportSeededPermissions();

        $this->components->warn(
            'If your app still runs scripts/patch-larafire-super-admin.php, remove it — Larafire already uses Gate/$user->can() for Super Admin.'
        );

        return $result;
    }

    /**
     * nwidart host without Foundation: its sidebar includes `{module}::partials.menu` for each
     * enabled module, so an enabled (code-free) Modules/Firewall makes the Firewall group appear.
     */
    private function installModulesBridge(FoundationBridgeInstaller $bridge): bool
    {
        $this->newLine();
        $this->components->info('nwidart/laravel-modules detected — adding Modules/Firewall (sidebar menu + permissions)');

        $result = $bridge->installModulesBridge();

        if ($result['legacy'] ?? false) {
            $this->components->warn('Modules/Firewall is still the old full module, so the menu module was not installed. '
                .'Close programs using that folder and run php artisan larafire:install again.');

            return false;
        }

        $this->components->twoColumnDetail('Modules/Firewall', $result['module'] ? 'created' : 'refreshed');
        $this->components->twoColumnDetail('modules_statuses.json', $result['statuses'] ? 'Firewall enabled' : 'Firewall already enabled');

        // Caches first, then seed in a fresh process: this one may already hold the old module statuses.
        $this->clearCaches();
        $this->seedModulePermissions(freshProcess: true);
        $this->reportSeededPermissions();

        return true;
    }

    /**
     * The host's role screen lists permissions from the database, so say plainly if ours are missing.
     */
    private function reportSeededPermissions(): void
    {
        try {
            $table = (string) config('permission.table_names.permissions', 'permissions');

            if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                return;
            }

            $expected = array_column((array) require dirname(__DIR__, 3).'/config/permissions.php', 'name');
            $found = \Illuminate\Support\Facades\DB::table($table)->whereIn('name', $expected)->count();
        } catch (\Throwable) {
            return;
        }

        if ($found >= count($expected)) {
            $this->components->twoColumnDetail('Firewall permissions', $found.' in the database (Roles & Permissions)');

            return;
        }

        $this->components->warn('Only '.$found.' of '.count($expected).' Firewall permissions are in the database. Run:');
        $this->line(class_exists('Modules\\RolePermission\\Database\\Seeders\\RolePermissionPermissionsSeeder')
            ? '  php artisan db:seed --class="Modules\\RolePermission\\Database\\Seeders\\RolePermissionPermissionsSeeder" --force'
            : '  php artisan larafire:install --permissions');
    }

    private function seedModulePermissions(bool $freshProcess = false): void
    {
        $seeder = 'Modules\\RolePermission\\Database\\Seeders\\RolePermissionPermissionsSeeder';

        if (class_exists($seeder) && $freshProcess) {
            $this->components->task('Seeding RolePermission permissions', function () use ($seeder): bool {
                $php = (new \Symfony\Component\Process\PhpExecutableFinder)->find(false) ?: 'php';
                $process = new \Symfony\Component\Process\Process(
                    [$php, base_path('artisan'), 'db:seed', '--class='.$seeder, '--force', '--no-interaction'],
                    base_path(), null, null, 300.0,
                );
                $process->run();

                if (! $process->isSuccessful()) {
                    $this->components->warn('Permission seeder failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));
                }

                return $process->isSuccessful();
            });

            return;
        }

        if (class_exists($seeder)) {
            try {
                $this->components->task('Seeding RolePermission permissions', function () use ($seeder): void {
                    Artisan::call('db:seed', ['--class' => $seeder, '--force' => true], $this->output);
                });
            } catch (\Throwable $exception) {
                $this->components->warn('Permission seeder failed: '.$exception->getMessage());
            }
        }
        // No host seeder: reportSeededPermissions() says what to do if permissions are missing.
    }

    private function clearCaches(): void
    {
        try {
            $this->components->task('optimize:clear', function (): void {
                Artisan::call('optimize:clear', [], $this->output);
            });
        } catch (\Throwable $exception) {
            $this->components->warn('optimize:clear failed: '.$exception->getMessage());
        }
    }

    /**
     * An old full Modules/Firewall module (the in-app module LaraFire grew out of) registers the
     * same admin.firewall.* routes, so both can't run. Back it up, take it out of Modules/ and
     * point bootstrap/app.php at the package middleware. Data tables are shared and kept.
     *
     * @return array<string, mixed>|null|false  null = nothing to do, false = stop install
     */
    private function replaceLegacyModule(): array|null|false
    {
        if (! LegacyFirewallModule::isLegacy()) {
            return null;
        }

        $this->newLine();
        $this->components->warn('Found an older full Firewall module in Modules/Firewall (not the LaraFire bridge).');
        $this->line('  It registers the same routes as LaraFire (admin.firewall.*), so it will be backed up');
        $this->line('  to storage/app/larafire and replaced. Your firewall data (rules, IPs, logs) is kept.');

        if ($this->input->isInteractive() && ! $this->option('force')
            && ! $this->confirm('Replace the old module with LaraFire now?', true)) {
            $this->components->error('Install stopped. Nothing was changed.');

            return false;
        }

        try {
            $result = LegacyFirewallModule::replace();
        } catch (\Throwable $exception) {
            $this->components->error($exception->getMessage());

            return false;
        }

        $relative = ltrim(str_replace(base_path(), '', $result['backup']), '\\/');
        $this->components->twoColumnDetail('Old module backed up to', $relative);
        $this->components->twoColumnDetail('Modules/Firewall', $result['removed'] ? 'moved to the backup' : '<fg=yellow>disabled (folder in use)</>');

        if ($result['bootstrap_patched']) {
            $this->components->twoColumnDetail('bootstrap/app.php', 'old module middleware lines removed (LaraFire attaches itself)');
        }

        if ($result['error'] !== null) {
            $this->components->warn($result['error']);
        }

        foreach (LegacyFirewallModule::remainingReferences() as $file) {
            $this->components->warn('Still references Modules\\Firewall classes: '.$file.' — switch it to the Larafire\\ namespace.');
        }

        // The package was dormant while the module was active: register its migrations now.
        $this->laravel['migrator']->path(dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations');

        // Cached routes/config still hold the old module's definitions.
        try {
            Artisan::call('optimize:clear');
            $this->components->twoColumnDetail('Caches', 'cleared (routes, config, views)');
        } catch (\Throwable $exception) {
            $this->components->warn('Run php artisan optimize:clear — clearing caches failed: '.$exception->getMessage());
        }

        return $result;
    }

    /**
     * The old module enforced every rule from its own config. Keep that (Custom profile)
     * instead of silently switching the site to the Basic preset.
     */
    private function keepLegacyBehaviour(): void
    {
        try {
            if (FirewallSetting::getValue('profile') === null) {
                FirewallSetting::putValue('profile', ['value' => ProtectionProfiles::CUSTOM]);
                $this->components->twoColumnDetail('Protection profile', 'Custom (keeps the old module\'s rule settings)');
            }
        } catch (\Throwable $exception) {
            $this->components->warn('Could not store the protection profile: '.$exception->getMessage());
        }
    }

    /**
     * Two route definitions with one name make route:cache fail. Report it instead of letting
     * the next deploy find it.
     */
    private function checkDuplicateRouteNames(): void
    {
        $seen = [];
        $duplicates = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if ($name === null || ! str_contains($name, 'firewall')) {
                continue;
            }

            if (isset($seen[$name])) {
                $duplicates[$name] = true;
            }

            $seen[$name] = true;
        }

        if ($duplicates === []) {
            return;
        }

        $this->components->warn('Duplicate route names: '.implode(', ', array_slice(array_keys($duplicates), 0, 5))
            .'. Another module still defines LaraFire routes; route:cache will fail until it is removed or disabled.');
    }

    /**
     * Admin pages inside the host's own layout (its CSS, sidebar, navbar) when that layout is
     * Bootstrap-based like LaraFire's pages; otherwise LaraFire's standalone shell.
     */
    private function resolveUiLayout(bool $foundationPresent, bool $custom): string
    {
        $option = strtolower(trim((string) $this->option('ui')));

        if (in_array($option, ['host', 'standalone'], true)) {
            $this->components->twoColumnDetail('Admin UI layout', $option === 'host' ? 'Host app layout (--ui)' : 'LaraFire standalone (--ui)');

            return $option;
        }

        if ($foundationPresent) {
            $this->components->twoColumnDetail('Admin UI layout', 'Foundation <x-module-layout>');

            return 'auto';
        }

        $host = app(\Larafire\Support\HostThemeDetector::class)->detect();

        if (! $host['usable']) {
            $this->components->twoColumnDetail('Admin UI layout', 'LaraFire standalone ('.$host['reason'].')');

            return 'auto';
        }

        if ($custom && ! $this->confirm('Show LaraFire inside your app layout ('.$host['reason'].')?', true)) {
            $this->components->twoColumnDetail('Admin UI layout', 'LaraFire standalone');

            return 'standalone';
        }

        $this->components->twoColumnDetail('Admin UI layout', 'Host app — '.$host['reason']
            .($host['slot'] ? ', breadcrumbs in $'.$host['slot'] : ''));

        return 'host';
    }

    /**
     * auto (default)  — no questions: Runtime and Frontend auto-detected, English.
     * custom          — `--custom` / `--mode=custom`: ask runtime, frontend, languages, views.
     */
    private function resolveMode(): string
    {
        if ($this->option('custom')) {
            return 'custom';
        }

        $option = strtolower(trim((string) $this->option('mode')));

        if ($option === '') {
            return 'auto';
        }

        if (! in_array($option, ['auto', 'custom'], true)) {
            throw new \InvalidArgumentException('Invalid --mode. Use: auto, custom');
        }

        return $option;
    }

    private function resolveFlavor(bool $ask = true): RuntimeFlavor
    {
        $option = strtolower((string) $this->option('flavor'));

        if ($option !== '') {
            $flavor = RuntimeFlavor::tryFrom($option);

            if ($flavor === null) {
                throw new \InvalidArgumentException('Invalid --flavor. Use: auto, laravel, go, rust');
            }

            return $flavor;
        }

        if (! $ask || ! $this->input->isInteractive()) {
            return RuntimeFlavor::Auto;
        }

        if (function_exists('Laravel\\Prompts\\select')) {
            $value = \Laravel\Prompts\select(
                label: 'Which Larafire runtime do you want?',
                options: [
                    RuntimeFlavor::Auto->value => RuntimeFlavor::Auto->label(),
                    RuntimeFlavor::Laravel->value => RuntimeFlavor::Laravel->label(),
                    RuntimeFlavor::Go->value => RuntimeFlavor::Go->label(),
                    RuntimeFlavor::Rust->value => RuntimeFlavor::Rust->label(),
                ],
                default: RuntimeFlavor::Auto->value,
                hint: 'Auto detect uses a Go/Rust binary when present, otherwise Laravel PHP.',
            );

            return RuntimeFlavor::from($value);
        }

        $picked = (string) $this->choice(
            'Which Larafire runtime do you want?',
            [
                'auto' => RuntimeFlavor::Auto->label(),
                'laravel' => RuntimeFlavor::Laravel->label(),
                'go' => RuntimeFlavor::Go->label(),
                'rust' => RuntimeFlavor::Rust->label(),
            ],
            'auto'
        );

        return RuntimeFlavor::tryFrom($picked) ?? RuntimeFlavor::Auto;
    }

    /**
     * @return list<string>
     */
    private function resolveLocales(bool $ask = true): array
    {
        $option = strtolower((string) $this->option('locales'));

        // The first language is the admin default; English is always kept as the fallback.
        if ($option !== '') {
            $locales = [];

            foreach (array_filter(array_map('trim', explode(',', $option))) as $code) {
                $known = Languages::normalize($code);

                if ($known === null || strtolower($known) !== str_replace('_', '-', $code)) {
                    throw new \InvalidArgumentException('Invalid --locales value "'.$code.'". Supported: '.implode(', ', array_keys(Languages::ALL)));
                }

                $locales[] = $known;
            }

            return $this->withEnglish($locales);
        }

        if (! $ask || ! $this->input->isInteractive()) {
            return ['en'];
        }

        $options = Languages::options();

        if (function_exists('Laravel\\Prompts\\select')) {
            $default = (string) \Laravel\Prompts\select(
                label: 'Which language should the LaraFire admin use?',
                options: $options,
                default: 'en',
                scroll: 10,
                hint: 'Anyone can change it later in Settings → Language.',
            );
        } else {
            $default = (string) $this->choice('Which language should the LaraFire admin use?', $options, 'en');
        }

        return $this->withEnglish([Languages::normalize($default) ?? 'en']);
    }

    /**
     * @param  list<string>  $locales
     * @return list<string>
     */
    private function withEnglish(array $locales): array
    {
        $locales = array_values(array_unique($locales));

        if (! in_array('en', $locales, true)) {
            $locales[] = 'en';
        }

        return $locales;
    }

    private function resolveFrontend(bool $ask = true): FrontendStack
    {
        $option = strtolower((string) $this->option('frontend'));

        if ($option !== '') {
            $stack = FrontendStack::tryFrom($option);

            if ($stack === null) {
                throw new \InvalidArgumentException('Invalid --frontend. Use: auto, blade, vue, react, api');
            }

            return $stack;
        }

        if (! $ask || ! $this->input->isInteractive()) {
            return FrontendStack::Auto;
        }

        if (function_exists('Laravel\\Prompts\\select')) {
            $value = \Laravel\Prompts\select(
                label: 'Which frontend does your Laravel app use?',
                options: [
                    FrontendStack::Auto->value => FrontendStack::Auto->label(),
                    FrontendStack::Blade->value => FrontendStack::Blade->label(),
                    FrontendStack::Vue->value => FrontendStack::Vue->label(),
                    FrontendStack::React->value => FrontendStack::React->label(),
                    FrontendStack::Api->value => FrontendStack::Api->label(),
                ],
                default: FrontendStack::Auto->value,
                hint: 'WAF works with all of these. Admin UI is self-contained Blade.',
            );

            return FrontendStack::from($value);
        }

        $picked = (string) $this->choice(
            'Which frontend does your Laravel app use?',
            [
                'auto' => FrontendStack::Auto->label(),
                'blade' => FrontendStack::Blade->label(),
                'vue' => FrontendStack::Vue->label(),
                'react' => FrontendStack::React->label(),
                'api' => FrontendStack::Api->label(),
            ],
            'auto'
        );

        return FrontendStack::tryFrom($picked) ?? FrontendStack::Auto;
    }

    private function publishAssets(bool $askViews = true): void
    {
        $params = [
            '--provider' => 'Larafire\\Providers\\LarafireServiceProvider',
            '--tag' => 'larafire-config',
            '--force' => (bool) $this->option('force'),
        ];

        $this->components->task('Publishing config', function () use ($params): void {
            Artisan::call('vendor:publish', $params, $this->output);
        });

        $this->components->task('Publishing chart assets (offline ECharts)', function (): void {
            Artisan::call('vendor:publish', [
                '--provider' => 'Larafire\\Providers\\LarafireServiceProvider',
                '--tag' => 'larafire-assets',
                '--force' => (bool) $this->option('force'),
            ], $this->output);
        });

        $publishViews = false;

        if ($askViews && $this->input->isInteractive()) {
            $publishViews = function_exists('Laravel\\Prompts\\confirm')
                ? (bool) \Laravel\Prompts\confirm('Publish Firewall views for customization?', false)
                : (bool) $this->confirm('Publish Firewall views for customization?', false);
        }

        if ($publishViews) {
            $this->components->task('Publishing views', function (): void {
                Artisan::call('vendor:publish', [
                    '--provider' => 'Larafire\\Providers\\LarafireServiceProvider',
                    '--tag' => 'larafire-views',
                    '--force' => (bool) $this->option('force'),
                ], $this->output);
            });
        }
    }

    private function prepareRuntime(RuntimeFlavor $effective, RuntimeDetector $detector): void
    {
        if ($effective === RuntimeFlavor::Laravel) {
            $this->components->bulletList([
                'Using pure Laravel PHP WAF middleware.',
                'No Go/Rust sidecar required.',
            ]);

            return;
        }

        $engine = $effective->value;
        $binDir = base_path('bin');

        if (! is_dir($binDir)) {
            mkdir($binDir, 0755, true);
        }

        $readme = $binDir.DIRECTORY_SEPARATOR.'LARAFIRE_'.strtoupper($engine).'.md';
        $stub = <<<MD
# Larafire {$effective->label()}

Place the `larafire-{$engine}` binary in this `bin/` directory (or set `FIREWALL_RUNTIME_BINARY_{$engine}`).

Expected names:
- `bin/larafire-{$engine}`
- `bin/larafire-{$engine}.exe` (Windows)

Laravel keeps the Firewall admin UI; the {$engine} engine handles high-throughput request inspection when configured.
MD;

        if (! is_file($readme)) {
            file_put_contents($readme, $stub);
        }

        $path = $detector->binaryPath($engine);

        if ($path && $detector->binaryExists($engine)) {
            $this->components->info(ucfirst($engine).' binary found: '.$path);
            $env = app(EnvEditor::class);
            $env->set('FIREWALL_RUNTIME_BINARY_'.strtoupper($engine), $path);
        } else {
            $this->components->warn(ucfirst($engine).' binary not found yet. Added instructions at bin/LARAFIRE_'.strtoupper($engine).'.md');
        }
    }

    /**
     * @param  array{module: bool, statuses: bool, sidebar: bool|string, path: string}|null  $foundationResult
     */
    /**
     * Save the modes in the settings too, so a later choice made with larafire:mode and this
     * install agree. Without the tables (--no-migrate) the .env values above decide.
     *
     * @param  array{gui: bool, cli: bool}  $modes
     */
    private function saveModes(array $modes): void
    {
        try {
            \Larafire\Support\LarafireModes::save($modes['gui'], $modes['cli']);
            FirewallSetting::forgetCache();
        } catch (\Throwable) {
            // Settings table not there yet: FIREWALL_GUI / FIREWALL_CLI apply.
        }
    }

    /**
     * @param  array{gui: bool, cli: bool}  $modes
     */
    private function printModes(array $modes): void
    {
        $this->newLine();
        $this->components->info('Management mode: '.\Larafire\Support\LarafireModes::label($modes));
        $this->components->twoColumnDetail('GUI mode (admin pages)', $modes['gui'] ? '<fg=green>on</>' : '<fg=yellow>off</> — the admin pages show how to turn them on');
        $this->components->twoColumnDetail('CLI mode (artisan commands)', $modes['cli'] ? '<fg=green>on</> — php artisan larafire:help lists them' : '<fg=yellow>off</> — management commands refuse to run');
        $this->line('  <fg=gray>Change later: php artisan larafire:mode gui|cli|both, or one mode with --enable / --disable</>');
    }

    private function printNextSteps(
        RuntimeFlavor $effective,
        FrontendStack $frontend,
        bool $foundationPresent = false,
        ?array $foundationResult = null,
    ): void {
        $this->newLine();
        $this->components->info('Next steps');

        $groups = implode(', ', (array) config('firewall.middleware_groups', ['web', 'mobile', 'api']));

        $steps = [
            'Auto-attach is ON for groups: '.$groups.' (FIREWALL_MIDDLEWARE_GROUPS / FIREWALL_AUTO_ATTACH)',
            'Or wire manually in bootstrap/app.php:',
            '  foreach (config(\'firewall.middleware_groups\') as $group) {',
            '      $middleware->prependToGroup($group, \\Larafire\\Http\\Middleware\\Firewall::class);',
            '  }',
        ];

        if ($foundationPresent) {
            $steps[] = 'UI layout: auto → Foundation <x-module-layout> (FIREWALL_UI_LAYOUT)';
            $steps[] = 'Foundation sidebar: hard-refresh admin — look for Firewall group';
            $steps[] = 'Verify: php artisan module:list && php artisan route:list --name=admin.firewall.dashboard';
            $steps[] = 'Do NOT @include Larafire\'s Blade sidebar into Foundation — host chrome + thin module menu';
            if (is_array($foundationResult) && in_array($foundationResult['sidebar'], ['missing', 'manual'], true)) {
                $steps[] = "Add to config/sidebar.php: 'firewall' => ['label' => 'Firewall', 'icon' => 'ph ph-shield-warning']";
            }
        } else {
            $steps[] = config('firewall.ui.layout') === 'host'
                ? 'Open admin UI: /admin/firewall (inside your app layout and CSS; FIREWALL_UI_LAYOUT=standalone for LaraFire\'s own shell)'
                : 'Open admin UI: /admin/firewall (standalone layout; FIREWALL_UI_LAYOUT=host to use your <x-app-layout>)';
            if (! \Larafire\Support\AdminLauncher::hostMenuListsFirewall()) {
                $steps[] = 'Signed-in admins see a "Firewall" button in the corner of your pages (Settings → Admin shortcut)';
                $steps[] = 'To list Firewall in your own sidebar instead: php artisan larafire:menu';
            }
        }

        if ($frontend->isSpa()) {
            $steps[] = 'SPA/API clients receive JSON block responses ({"error":"firewall_blocked"})';
        }

        if (in_array($effective, [RuntimeFlavor::Go, RuntimeFlavor::Rust], true)) {
            $steps[] = 'Install the '.$effective->value.' binary into bin/larafire-'.$effective->value;
            $steps[] = 'Restart your app / queue workers after placing the binary';
        }

        $this->components->bulletList($steps);
        $this->warnAboutAdminAccess($foundationPresent);
    }

    /**
     * Starter-kit apps (Vue, React, Livewire Flux): add Firewall to their sidebar, if the user agrees.
     */
    private function offerStarterKitMenu(): void
    {
        $kit = \Larafire\Support\StarterKitMenu::detect();

        if ($kit === null || \Larafire\Support\StarterKitMenu::installed()) {
            return;
        }

        $file = \Larafire\Support\StarterKitMenu::relative($kit['file']);

        if (! $this->input->isInteractive() || ! $this->confirm('Add "Firewall" to your sidebar ('.$file.')?', true)) {
            $this->components->twoColumnDetail('Sidebar', 'not changed (later: php artisan larafire:menu --install)');

            return;
        }

        $result = \Larafire\Support\StarterKitMenu::install();
        $this->components->twoColumnDetail('Sidebar Firewall entry', match ($result) {
            'added' => 'added to '.$file,
            'manual' => '<fg=yellow>could not patch '.$file.'</> (see php artisan larafire:menu)',
            default => $result,
        });

        if ($result === 'added' && \Larafire\Support\StarterKitMenu::needsBuild($kit['kind'])) {
            $this->rebuildAssets();
        }
    }

    /**
     * A plain Laravel app often has no login page and no role package yet: say what that means
     * for the admin UI instead of leaving the user to find a 401 or an open admin later.
     */
    private function warnAboutAdminAccess(bool $foundationPresent): void
    {
        $prefix = trim((string) config('firewall.route_prefix', 'admin'), '/');
        $url = '/'.($prefix === '' ? 'firewall' : $prefix.'/firewall');

        if (! \Illuminate\Support\Facades\Route::has('login')) {
            $this->components->warn('This app has no login page (no route named "login"), so nobody can open '.$url.' yet.');
            $this->line('  The firewall already protects your site. To use the admin, add a login page first,');
            $this->line('  e.g. a Laravel starter kit or laravel/fortify.');
        }

        if ($foundationPresent || \Larafire\Support\FirewallAccess::permissionsActive()
            || \Larafire\Support\FirewallAccess::admins() !== []) {
            return;
        }

        if (class_exists(\Spatie\Permission\Models\Permission::class)) {
            $this->components->warn('spatie/laravel-permission is installed, but there are no Firewall permissions yet, so every signed-in user can manage the firewall at '.$url.'.');
            $this->line('  Either create them and give them to a role:  php artisan larafire:install --permissions');
            $this->line('  or limit the admin in .env:  FIREWALL_ADMINS=you@example.com   (emails or user IDs, comma separated)');

            return;
        }

        $this->components->warn('No role/permission package found, so every signed-in user can manage the firewall at '.$url.'.');
        $this->line('  Limit it to yourself in .env:  FIREWALL_ADMINS=you@example.com   (emails or user IDs, comma separated)');

    }

    /**
     * Spatie without Foundation: create the Firewall permissions on request only. Once they exist
     * LaraFire enforces them, so every user, the owner included, needs a role that has them.
     */
    private function createSpatiePermissions(): void
    {
        if (! class_exists(\Spatie\Permission\Models\Permission::class)) {
            $this->components->warn('--permissions needs spatie/laravel-permission, which is not installed.');

            return;
        }

        try {
            $table = (string) config('permission.table_names.permissions', 'permissions');
            $hasModuleName = \Illuminate\Support\Facades\Schema::hasColumn($table, 'module_name');
            $guard = (string) config('auth.defaults.guard', 'web');
            $rows = (array) require dirname(__DIR__, 3).'/config/permissions.php';
            $created = 0;

            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['name'])) {
                    continue;
                }

                $attributes = ['name' => $row['name'], 'guard_name' => $guard];
                $values = $hasModuleName ? ['module_name' => $row['module_name'] ?? 'Firewall'] : [];

                if (\Spatie\Permission\Models\Permission::query()->where($attributes)->exists()) {
                    continue;
                }

                \Spatie\Permission\Models\Permission::query()->create($attributes + $values);
                $created++;
            }

            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
            FirewallAccess::forgetPermissionsCache();
        } catch (\Throwable $exception) {
            $this->components->warn('Could not create Firewall permissions: '.$exception->getMessage());

            return;
        }

        $this->components->twoColumnDetail('Firewall permissions', $created.' created ('.count($rows).' in total)');
        $this->components->warn('LaraFire now enforces these permissions: give them to your admin role, or nobody can open the admin. For example:');
        $this->line("  php artisan tinker --execute=\"Spatie\\\\Permission\\\\Models\\\\Role::findOrCreate('Firewall Admin')->givePermissionTo(Spatie\\\\Permission\\\\Models\\\\Permission::where('name', 'like', '%Firewall%')->get()); App\\\\Models\\\\User::find(1)->assignRole('Firewall Admin');\"");
    }
}
