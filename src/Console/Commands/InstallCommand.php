<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Larafire\Enums\FrontendStack;
use Larafire\Enums\RuntimeFlavor;
use Larafire\Support\EnvEditor;
use Larafire\Support\FrontendDetector;
use Larafire\Support\RuntimeDetector;

class InstallCommand extends Command
{
    protected $signature = 'larafire:install
                            {--flavor= : auto|laravel|go|rust}
                            {--frontend= : auto|blade|vue|react|api}
                            {--no-migrate : Skip running migrations}
                            {--force : Overwrite published assets}';

    protected $description = 'Install Larafire (runtime + Blade/Vue/React/API frontend)';

    public function handle(RuntimeDetector $detector, FrontendDetector $frontends, EnvEditor $env): int
    {
        $this->components->info('Larafire installer');

        try {
            $flavor = $this->resolveFlavor();
            $frontend = $this->resolveFrontend();
        } catch (\InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line('');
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

        $this->publishAssets();

        if (! $this->option('no-migrate')) {
            $this->components->task('Running migrations', function (): void {
                Artisan::call('migrate', ['--force' => true], $this->output);
            });
        }

        $written = $env->set('FIREWALL_RUNTIME', $flavor->value);
        $env->set('FIREWALL_RUNTIME_ENGINE', $effective->engine()->value);
        $env->set('FIREWALL_FRONTEND', $frontend->value);

        if ($effectiveFrontend->isSpa()) {
            $env->set('FIREWALL_JSON_BLOCK', 'true');
        }

        if ($written) {
            $this->components->info('Updated .env (runtime + frontend).');
        } else {
            $this->components->warn('Could not write .env — set FIREWALL_RUNTIME / FIREWALL_FRONTEND manually.');
        }

        config([
            'firewall.runtime.flavor' => $flavor->value,
            'firewall.runtime.engine' => $effective->engine()->value,
            'firewall.frontend.stack' => $effectiveFrontend->value,
            'firewall.frontend.json_block_responses' => $effectiveFrontend->isSpa() || (bool) config('firewall.frontend.json_block_responses', true),
        ]);

        $this->prepareRuntime($effective, $detector);
        $this->printNextSteps($effective, $effectiveFrontend);

        $this->components->success(
            'Larafire installed ('.$effective->label().' · '.$effectiveFrontend->label().').'
        );

        return self::SUCCESS;
    }

    private function resolveFlavor(): RuntimeFlavor
    {
        $option = strtolower((string) $this->option('flavor'));

        if ($option !== '') {
            $flavor = RuntimeFlavor::tryFrom($option);

            if ($flavor === null) {
                throw new \InvalidArgumentException('Invalid --flavor. Use: auto, laravel, go, rust');
            }

            return $flavor;
        }

        if (! $this->input->isInteractive()) {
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

    private function resolveFrontend(): FrontendStack
    {
        $option = strtolower((string) $this->option('frontend'));

        if ($option !== '') {
            $stack = FrontendStack::tryFrom($option);

            if ($stack === null) {
                throw new \InvalidArgumentException('Invalid --frontend. Use: auto, blade, vue, react, api');
            }

            return $stack;
        }

        if (! $this->input->isInteractive()) {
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

    private function publishAssets(): void
    {
        $params = [
            '--provider' => 'Larafire\\Providers\\LarafireServiceProvider',
            '--tag' => 'larafire-config',
            '--force' => (bool) $this->option('force'),
        ];

        $this->components->task('Publishing config', function () use ($params): void {
            Artisan::call('vendor:publish', $params, $this->output);
        });

        $publishViews = false;

        if ($this->input->isInteractive()) {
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

    private function printNextSteps(RuntimeFlavor $effective, FrontendStack $frontend): void
    {
        $this->newLine();
        $this->components->info('Next steps');

        $groups = implode(', ', (array) config('firewall.middleware_groups', ['web', 'mobile', 'api']));

        $steps = [
            'Auto-attach is ON for groups: '.$groups.' (FIREWALL_MIDDLEWARE_GROUPS / FIREWALL_AUTO_ATTACH)',
            'Or wire manually in bootstrap/app.php:',
            '  foreach (config(\'firewall.middleware_groups\') as $group) {',
            '      $middleware->prependToGroup($group, \\Larafire\\Http\\Middleware\\Firewall::class);',
            '  }',
            'Open admin UI: /admin/firewall (works beside Blade, Vue, React, or API apps)',
        ];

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
