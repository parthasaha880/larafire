<?php

namespace Larafire\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->routes(function (): void {
            $this->mapWebRoutes();
            $this->mapApiRoutes();
        });
    }

    protected function mapWebRoutes(): void
    {
        Route::middleware('web')
            ->group($this->packagePath('routes/web.php'));
    }

    protected function mapApiRoutes(): void
    {
        $api = $this->packagePath('routes/api.php');

        if (! is_file($api)) {
            return;
        }

        Route::middleware('api')
            ->prefix('api')
            ->name('api.')
            ->group($api);
    }

    protected function packagePath(string $path = ''): string
    {
        $base = dirname(__DIR__, 2);

        return $path === '' ? $base : $base.DIRECTORY_SEPARATOR.ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }
}
