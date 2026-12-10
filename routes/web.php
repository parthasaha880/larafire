<?php

use Illuminate\Support\Facades\Route;
use Larafire\Http\Controllers\FirewallDashboardController;
use Larafire\Http\Controllers\FirewallIpController;
use Larafire\Http\Controllers\FirewallLogController;
use Larafire\Http\Controllers\FirewallReportController;
use Larafire\Http\Controllers\FirewallRuleController;
use Larafire\Http\Controllers\FirewallSettingsController;

$prefix = trim((string) config('firewall.route_prefix', 'admin'), '/');
$middleware = config('firewall.route_middleware', ['web', 'auth']);

if (! is_array($middleware)) {
    $middleware = array_values(array_filter(array_map('trim', explode(',', (string) $middleware))));
}

$middleware = array_values(array_filter($middleware, static fn ($name): bool => is_string($name) && $name !== ''));

if ($middleware === []) {
    $middleware = ['web', 'auth'];
}

Route::middleware($middleware)
    ->prefix($prefix === '' ? 'firewall' : $prefix.'/firewall')
    ->name('admin.firewall.')
    ->group(function (): void {
        Route::get('/', FirewallDashboardController::class)->name('dashboard');
        Route::get('live-attacks', [FirewallDashboardController::class, 'liveAttacks'])->name('live-attacks');

        Route::get('settings', [FirewallSettingsController::class, 'index'])->name('settings.index');
        Route::post('settings', [FirewallSettingsController::class, 'update'])->name('settings.update');

        Route::get('report', [FirewallReportController::class, 'show'])->name('report.show');
        Route::get('report/print', [FirewallReportController::class, 'print'])->name('report.print');
        Route::get('report/pdf', [FirewallReportController::class, 'pdf'])->name('report.pdf');
        Route::post('report/send', [FirewallReportController::class, 'send'])->name('report.send');

        Route::delete('logs/clear', [FirewallLogController::class, 'destroyAll'])->name('logs.clear');
        Route::resource('logs', FirewallLogController::class)->only(['index', 'show', 'destroy']);

        Route::post('ips/quick-block', [FirewallIpController::class, 'quickBlock'])->name('ips.quick-block');
        Route::resource('ips', FirewallIpController::class)->except(['show']);

        Route::post('rules/generate-defaults', [FirewallRuleController::class, 'generateDefaults'])
            ->name('rules.generate-defaults');
        Route::post('rules/{rule}/toggle', [FirewallRuleController::class, 'toggle'])
            ->name('rules.toggle');
        Route::resource('rules', FirewallRuleController::class)->except(['show']);
    });
