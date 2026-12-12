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
use Larafire\Support\RuntimeDetector;

class InstallCommand extends Command
{
    protected $signature = 'larafire:install
                            {--custom : Ask for runtime, frontend and languages instead of using Auto defaults}
                            {--mode= : auto (default, no questions) | custom (same as --custom)}
                            {--flavor= : auto|laravel|go|rust}
                            {--frontend= : auto|blade|vue|react|api}
                            {--locales= : Comma-separated locales, e.g. en or en,bn (default: en)}
                            {--no-migrate : Skip running migrations}
                            {--skip-foundation : Skip Foundation module bridge even if detected}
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

        $defaultLocale = in_array('en', $locales, true) ? 'en' : ($locales[0] ?? 'en');
        $this->components->twoColumnDetail('Languages', implode(', ', $locales).' (default: '.$defaultLocale.')');

        $foundationPresent = $foundation->present();
        $this->components->twoColumnDetail(
            'mrjthedifferent/laravel-foundation',
            $foundationPresent ? 'detected' : 'not present'
        );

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
        $env->set('FIREWALL_UI_LAYOUT', 'auto');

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
            'firewall.ui.layout' => 'auto',
        ]);

        $this->prepareRuntime($effective, $detector);

        $foundationResult = null;

        if ($foundationPresent && ! $this->option('skip-foundation')) {
            $foundationResult = $this->installFoundationBridge($bridge);
        }

        FirewallAccess::forgetPermissionsCache();
        $this->printNextSteps($effective, $effectiveFrontend, $foundationPresent, $foundationResult);

        $this->components->success(
            'Larafire installed ('.$effective->label().' · '.$effectiveFrontend->label()
            .($foundationPresent ? ' · Foundation bridge' : '').').'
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
            $this->components->warn('Could not auto-patch config/sidebar.php — add:');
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

        $seeder = 'Modules\\RolePermission\\Database\\Seeders\\RolePermissionPermissionsSeeder';

        if (class_exists($seeder)) {
            try {
                $this->components->task('Seeding RolePermission permissions', function () use ($seeder): void {
                    Artisan::call('db:seed', ['--class' => $seeder, '--force' => true], $this->output);
                });
            } catch (\Throwable $exception) {
                $this->components->warn('Permission seeder failed: '.$exception->getMessage());
            }
        } else {
            $this->components->warn('RolePermissionPermissionsSeeder not found — seed Firewall permissions manually.');
        }

        try {
            $this->components->task('optimize:clear', function (): void {
                Artisan::call('optimize:clear', [], $this->output);
            });
        } catch (\Throwable $exception) {
            $this->components->warn('optimize:clear failed: '.$exception->getMessage());
        }

        $this->components->warn(
            'If your app still runs scripts/patch-larafire-super-admin.php, remove it — Larafire already uses Gate/$user->can() for Super Admin.'
        );

        return $result;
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

        if ($option !== '') {
            $locales = array_values(array_unique(array_filter(array_map(
                'trim',
                explode(',', $option)
            ))));

            foreach ($locales as $locale) {
                if (! in_array($locale, ['en', 'bn'], true)) {
                    throw new \InvalidArgumentException('Invalid --locales. Supported: en, bn');
                }
            }

            if ($locales === []) {
                $locales = ['en'];
            }

            if (! in_array('en', $locales, true)) {
                array_unshift($locales, 'en');
            }

            return $locales;
        }

        if (! $ask || ! $this->input->isInteractive()) {
            return ['en'];
        }

        if (function_exists('Laravel\\Prompts\\multiselect')) {
            $selected = \Laravel\Prompts\multiselect(
                label: 'Which languages should Larafire support?',
                options: [
                    'en' => 'English (default)',
                    'bn' => 'Bangla (optional)',
                ],
                default: ['en'],
                hint: 'English is always included. Bangla is optional and not required.',
                required: true,
            );

            $locales = array_values(array_unique(array_map('strval', $selected)));
        } else {
            $choice = (string) $this->choice(
                'Which languages should Larafire support?',
                [
                    'en' => 'English only (default)',
                    'en,bn' => 'English + Bangla',
                ],
                'en'
            );

            $locales = array_values(array_filter(array_map('trim', explode(',', $choice))));
        }

        if (! in_array('en', $locales, true)) {
            array_unshift($locales, 'en');
        }

        return array_values(array_unique($locales));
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
            $steps[] = 'Open admin UI: /admin/firewall (standalone layout; set FIREWALL_HOST_LAYOUT to reuse your app layout)';
        }

        if ($frontend->isSpa()) {
            $steps[] = 'SPA/API clients receive JSON block responses ({"error":"firewall_blocked"})';
        }

        if (in_array($effective, [RuntimeFlavor::Go, RuntimeFlavor::Rust], true)) {
            $steps[] = 'Install the '.$effective->value.' binary into bin/larafire-'.$effective->value;
            $steps[] = 'Restart your app / queue workers after placing the binary';
        }

        $this->components->bulletList($steps);
    }
}
