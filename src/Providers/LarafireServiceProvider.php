<?php

namespace Larafire\Providers;

use Illuminate\Auth\Events\Failed;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Larafire\Console\Commands\HelpCommand;
use Larafire\Console\Commands\InstallCommand;
use Larafire\Console\Commands\LoadFakeDataCommand;
use Larafire\Console\Commands\RemoveFakeDataCommand;
use Larafire\Console\Commands\SendFirewallReportCommand;
use Larafire\Console\Commands\UninstallCommand;
use Larafire\Console\Commands\UpdateCommand;
use Larafire\Support\FoundationBridgeInstaller;
use Larafire\Support\FoundationDetector;
use Larafire\Support\FrontendDetector;
use Larafire\Support\LegacyFirewallModule;
use Larafire\Support\RuntimeDetector;
use Larafire\Support\RuntimeManager;
use Larafire\Support\UiLayout;
use Larafire\Http\Middleware\Agent;
use Larafire\Http\Middleware\Bot;
use Larafire\Http\Middleware\Country;
use Larafire\Http\Middleware\Firewall;
use Larafire\Http\Middleware\Ip;
use Larafire\Http\Middleware\Lfi;
use Larafire\Http\Middleware\Login;
use Larafire\Http\Middleware\Php;
use Larafire\Http\Middleware\Referrer;
use Larafire\Http\Middleware\Rfi;
use Larafire\Http\Middleware\Session;
use Larafire\Http\Middleware\Sqli;
use Larafire\Http\Middleware\Swear;
use Larafire\Http\Middleware\Url;
use Larafire\Http\Middleware\Vpn;
use Larafire\Http\Middleware\Whitelist;
use Larafire\Http\Middleware\Xss;
use Larafire\Listeners\FailedLoginListener;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;
use Larafire\Models\FirewallRule;
use Larafire\Policies\FirewallIpPolicy;
use Larafire\Policies\FirewallLogPolicy;
use Larafire\Policies\FirewallRulePolicy;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallGeoService;
use Larafire\Services\FirewallPatternValidator;
use Larafire\Services\FirewallReportService;
use Larafire\Services\FirewallRuleService;
use Larafire\Services\FirewallService;
use Larafire\Services\LarafireUpdateService;
use Larafire\Services\RequestChannelResolver;
use Larafire\Support\FirewallAccess;
use Larafire\Support\Form;
use Larafire\Support\MiddlewareGroupAttacher;

class LarafireServiceProvider extends ServiceProvider
{
    protected string $nameLower = 'firewall';

    /**
     * @var array<string, class-string>
     */
    protected array $middlewareAliases = [
        'firewall.all' => Firewall::class,
        'firewall.ip' => Ip::class,
        'firewall.country' => Country::class,
        'firewall.vpn' => Vpn::class,
        'firewall.agent' => Agent::class,
        'firewall.bot' => Bot::class,
        'firewall.lfi' => Lfi::class,
        'firewall.php' => Php::class,
        'firewall.referrer' => Referrer::class,
        'firewall.rfi' => Rfi::class,
        'firewall.session' => Session::class,
        'firewall.sqli' => Sqli::class,
        'firewall.swear' => Swear::class,
        'firewall.url' => Url::class,
        'firewall.xss' => Xss::class,
        'firewall.whitelist' => Whitelist::class,
        'firewall.login' => Login::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom($this->packagePath('config/firewall.php'), 'firewall');

        if (! $this->legacyModuleActive() && is_file($this->packagePath('config/permissions.php'))) {
            $this->mergeConfigFrom($this->packagePath('config/permissions.php'), 'firewall.permissions_list');
            $this->app['config']->set(
                'firewall.permissions',
                require $this->packagePath('config/permissions.php')
            );
        }

        $this->app->singleton(FirewallConfig::class);
        $this->app->singleton(FirewallService::class);
        $this->app->singleton(FirewallRuleService::class);
        $this->app->singleton(FirewallGeoService::class);
        $this->app->singleton(FirewallReportService::class);
        $this->app->singleton(FirewallPatternValidator::class);
        $this->app->singleton(LarafireUpdateService::class);
        $this->app->singleton(RequestChannelResolver::class);
        $this->app->singleton(RuntimeDetector::class);
        $this->app->singleton(RuntimeManager::class);
        $this->app->singleton(FrontendDetector::class);
        $this->app->singleton(FoundationDetector::class);
        $this->app->singleton(FoundationBridgeInstaller::class);
        $this->app->singleton(UiLayout::class);
        $this->app->singleton(\Larafire\Support\HostThemeDetector::class);
        $this->app->singleton(\Larafire\Services\ThreatFeeds::class);
        $this->app->singleton(\Larafire\Services\ReputationService::class);
        $this->app->singleton(\Larafire\Services\CrawlerVerifier::class);
        $this->app->singleton(\Larafire\Services\ChallengeService::class);
        $this->app->singleton(\Larafire\Services\SecurityHeaders::class);
        $this->app->singleton(\Larafire\Services\AlertDispatcher::class);
        $this->app->singleton(\Larafire\Services\PerformanceStats::class);
        $this->app->singleton(\Larafire\Services\TrustedProxies::class);

        // Route::...->withoutFirewall() / ->withoutFirewallInputs() for the app's route files.
        \Larafire\Support\FirewallSkips::registerMacros();

        $this->registerFormFallback();

        if ($this->legacyModuleActive()) {
            // An old full Modules/Firewall module is still enabled and registers the same routes,
            // middleware aliases, views and listeners. Stay dormant (commands only) so the app keeps
            // working and route:cache never sees duplicate names; larafire:install replaces it.
            return;
        }

        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->registerPublishing();

        if ($this->legacyModuleActive()) {
            $this->registerCommands();

            return;
        }

        // The browser-check pass is signed already; the app's cookie encryption must leave it readable
        // wherever the Firewall middleware sits in the stack.
        if (method_exists(\Illuminate\Cookie\Middleware\EncryptCookies::class, 'except')) {
            \Illuminate\Cookie\Middleware\EncryptCookies::except([\Larafire\Services\ChallengeService::COOKIE]);
        }

        $this->loadMigrationsFrom($this->packagePath('database/migrations'));
        $this->loadViewsFrom($this->packagePath('resources/views'), $this->nameLower);
        $this->loadTranslationsFrom($this->packagePath('lang'), $this->nameLower);
        $this->loadJsonTranslationsFrom($this->packagePath('lang'));

        // Always available as <x-firewall::…> (universal package primitives).
        // Unprefixed <x-page-header> etc. are registered only in standalone mode
        // so host themes (Foundation) keep ownership of shared component names.
        Blade::anonymousComponentPath($this->packagePath('resources/views/components'), 'firewall');

        if (! app(UiLayout::class)->deferComponentsToHost()) {
            Blade::anonymousComponentPath($this->packagePath('resources/views/components'));
        }

        Gate::policy(FirewallIp::class, FirewallIpPolicy::class);
        Gate::policy(FirewallLog::class, FirewallLogPolicy::class);
        Gate::policy(FirewallRule::class, FirewallRulePolicy::class);

        Gate::before(static fn ($user, string $ability) => FirewallAccess::gateBefore($user, $ability));

        $this->registerMiddleware();
        $this->attachMiddlewareGroups();
        $this->trustProxiesGlobally();
        $this->validateFirewallPatterns();

        $this->registerCommands();

        $this->renderLoginRequired();

        // After every provider: Foundation's bridge module merges firewall.menu during its own boot.
        $this->app->booted(static fn () => \Larafire\Support\FoundationIntegration::boot());
        $this->app->booted(static fn () => \Larafire\Support\HostMenuIntegration::boot());

        // Any other app: a "Firewall" shortcut button on its pages, and the menu as an Inertia prop.
        Event::listen(\Illuminate\Foundation\Http\Events\RequestHandled::class, static function ($event): void {
            \Larafire\Support\AdminLauncher::handle($event->request, $event->response);
        });
        $this->shareMenuWithInertia();

        Event::listen(Failed::class, FailedLoginListener::class);

        // Threat feeds refresh daily when the app runs the scheduler (the command skips itself
        // when no rule uses them).
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, static function ($schedule): void {
            $schedule->command('larafire:feeds --quiet-when-unused')->dailyAt('03:17')->withoutOverlapping()->runInBackground();
            // Log retention (does nothing while it is off) and the lockdown's end time.
            $schedule->command('larafire:prune')->dailyAt('03:41')->withoutOverlapping()->runInBackground();
            // Automatic rule updates (CRS releases, rule feed); silent when none is set up.
            $schedule->command('larafire:rules update --quiet-when-unused')->dailyAt('04:07')->withoutOverlapping()->runInBackground();
        });

        // New tables and columns are used as soon as migrate has run, not 10 minutes later.
        Event::listen(\Illuminate\Database\Events\MigrationsEnded::class, static function (): void {
            \Larafire\Support\FirewallSchema::forget();
            \Illuminate\Support\Facades\Cache::forget('larafire.logs.has_fingerprint');
            \Illuminate\Support\Facades\Cache::forget('larafire.logs.has_country_code');
            \Larafire\Models\FirewallRule::forgetCache();
        });
    }

    /**
     * A fresh Laravel app has no route named "login", so a guest opening the firewall admin hit
     * "Route [login] not defined" (500). Answer those admin URLs with a 401 page that explains
     * what to add instead. Other URLs, and apps that do have a login route, are left alone.
     */
    protected function renderLoginRequired(): void
    {
        $handler = $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class);

        if (! method_exists($handler, 'renderable')) {
            return;
        }

        // Laravel 11+ apps redirect guests with route('login') inside the auth middleware itself,
        // so without a login route the error is a RouteNotFoundException, not AuthenticationException.
        $handler->renderable(function (\Throwable $e, $request) {
            $loginMissing = $e instanceof \Illuminate\Auth\AuthenticationException
                || ($e instanceof \Symfony\Component\Routing\Exception\RouteNotFoundException && str_contains($e->getMessage(), '[login]'));

            if (! $loginMissing || \Illuminate\Support\Facades\Route::has('login')
                || ! $request->routeIs('admin.firewall.*') || auth()->check()) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return response()->view('firewall::errors.login-required', [], 401);
        });
    }

    /**
     * Package views call \Larafire\Support\Form directly. The global Form / app('form') names are
     * only a fallback for hosts without their own builder: never take them over from
     * laravelcollective/html, konekt/html, spatie/laravel-html etc. (their Form alias is lazy, so
     * check it with autoloading on, which also covers config/app.php aliases).
     */
    protected function registerFormFallback(): void
    {
        // Decide after every provider has registered, so a host builder registered later still wins.
        $this->app->booting(function (): void {
            if (! $this->app->bound('form')) {
                $this->app->alias(Form::class, 'form');
            }

            if (! $this->hostAliases('Form') && ! class_exists('Form')) {
                class_alias(Form::class, 'Form');
            }
        });
    }

    protected function hostAliases(string $alias): bool
    {
        try {
            return array_key_exists($alias, \Illuminate\Foundation\AliasLoader::getInstance()->getAliases());
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * True while a legacy (pre-package) Modules/Firewall module is present and enabled.
     */
    protected function legacyModuleActive(): bool
    {
        try {
            return LegacyFirewallModule::isActive();
        } catch (\Throwable) {
            return false;
        }
    }

    protected function registerCommands(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            HelpCommand::class,
            InstallCommand::class,
            UninstallCommand::class,
            LoadFakeDataCommand::class,
            RemoveFakeDataCommand::class,
            SendFirewallReportCommand::class,
            UpdateCommand::class,
            \Larafire\Console\Commands\UpdateRunCommand::class,
            \Larafire\Console\Commands\DashboardCommand::class,
            \Larafire\Console\Commands\IpAllowCommand::class,
            \Larafire\Console\Commands\IpBlockCommand::class,
            \Larafire\Console\Commands\IpUnblockCommand::class,
            \Larafire\Console\Commands\IpSearchCommand::class,
            \Larafire\Console\Commands\TopIpsCommand::class,
            \Larafire\Console\Commands\StartCommand::class,
            \Larafire\Console\Commands\StopCommand::class,
            \Larafire\Console\Commands\RestartCommand::class,
            \Larafire\Console\Commands\StatusCommand::class,
            \Larafire\Console\Commands\MenuCommand::class,
            \Larafire\Console\Commands\FeedsCommand::class,
            \Larafire\Console\Commands\LockdownCommand::class,
            \Larafire\Console\Commands\PruneCommand::class,
            \Larafire\Console\Commands\AuditCommand::class,
            \Larafire\Console\Commands\RulesCommand::class,
            \Larafire\Console\Commands\CrsCommand::class,
            \Larafire\Console\Commands\BackupCommand::class,
            \Larafire\Console\Commands\ModeCommand::class,
            \Larafire\Console\Commands\ModeStatusCommand::class,
            \Larafire\Console\Commands\SettingsCommand::class,
            \Larafire\Console\Commands\LogsCommand::class,
            \Larafire\Console\Commands\IpListCommand::class,
            \Larafire\Console\Commands\IpUnallowCommand::class,
            \Larafire\Console\Commands\ReportCommand::class,
            \Larafire\Console\Commands\McpCommand::class,
        ]);
    }

    protected function registerPublishing(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            $this->packagePath('config/firewall.php') => config_path('firewall.php'),
        ], 'larafire-config');

        $this->publishes([
            $this->packagePath('resources/views') => resource_path('views/vendor/firewall'),
        ], 'larafire-views');

        $this->publishes([
            $this->packagePath('lang') => lang_path('vendor/firewall'),
        ], 'larafire-lang');

        $this->publishes([
            $this->packagePath('stubs/foundation') => base_path('Modules/Firewall'),
        ], 'larafire-foundation');

        $this->publishes([
            $this->packagePath('resources/assets/js/echarts.min.js') => public_path('vendor/larafire/echarts.min.js'),
            $this->packagePath('resources/assets/image/LaraFireLogo.avif') => public_path('vendor/larafire/LaraFireLogo.avif'),
        ], 'larafire-assets');
    }

    /**
     * Settings → Trusted proxies applies to the whole app, before routing (after Laravel's own
     * TrustProxies, so a choice made in LaraFire wins). With "app" it changes nothing.
     */
    protected function trustProxiesGlobally(): void
    {
        $push = static function ($kernel): void {
            if (is_object($kernel) && method_exists($kernel, 'pushMiddleware') && method_exists($kernel, 'hasMiddleware')
                && ! $kernel->hasMiddleware(\Larafire\Http\Middleware\TrustProxies::class)) {
                $kernel->pushMiddleware(\Larafire\Http\Middleware\TrustProxies::class);
            }
        };

        if ($this->app->resolved(\Illuminate\Contracts\Http\Kernel::class)) {
            $push($this->app->make(\Illuminate\Contracts\Http\Kernel::class));
        } else {
            $this->app->afterResolving(\Illuminate\Contracts\Http\Kernel::class, $push);
        }
    }

    protected function registerMiddleware(): void
    {
        /** @var Router $router */
        $router = $this->app['router'];

        // The detectors added later (rce, ssrf, rate, …) register from the firewall.all map.
        foreach ($this->middlewareAliases + Firewall::aliases() as $alias => $class) {
            $router->aliasMiddleware($alias, $class);
        }
    }

    /**
     * Inertia apps (Vue / React starter kits) get the pages the user may open as the "larafire"
     * prop, null without access, so their own sidebar can list Firewall (see larafire:menu).
     */
    protected function shareMenuWithInertia(): void
    {
        if (! class_exists(\Inertia\Inertia::class) || ! config('firewall.ui.inertia_share', true)) {
            return;
        }

        $this->app->booted(static function (): void {
            try {
                \Inertia\Inertia::share('larafire', static fn () => \Larafire\Support\FirewallMenu::forInertia());
            } catch (\Throwable) {
                // Inertia not usable here (console); nothing to share.
            }
        });
    }

    protected function attachMiddlewareGroups(): void
    {
        $this->app->booted(function (): void {
            app(MiddlewareGroupAttacher::class)->attach();
        });
    }

    protected function validateFirewallPatterns(): void
    {
        try {
            app(FirewallPatternValidator::class)->validateAndRepair();
        } catch (\Throwable $exception) {
            Log::warning('Firewall pattern validation skipped: '.$exception->getMessage());
        }
    }

    protected function packagePath(string $path = ''): string
    {
        $base = dirname(__DIR__, 2);

        return $path === '' ? $base : $base.DIRECTORY_SEPARATOR.ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }
}
