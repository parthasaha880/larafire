<?php

use Illuminate\Support\Facades\Route;
use Larafire\Http\Controllers\FirewallDashboardController;
use Larafire\Http\Controllers\FirewallIpController;
use Larafire\Http\Controllers\FirewallLogController;
use Larafire\Http\Controllers\FirewallManualController;
use Larafire\Http\Controllers\FirewallReportController;
use Larafire\Http\Controllers\FirewallRuleController;
use Larafire\Http\Controllers\FirewallSettingsController;
use Larafire\Http\Controllers\FirewallUpdateController;

// Bundled chart library — works offline (no CDN / host vendor copy required).
Route::get('larafire/assets/echarts.min.js', function () {
    $path = dirname(__DIR__).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.'js'.DIRECTORY_SEPARATOR.'echarts.min.js';

    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/javascript; charset=UTF-8',
        'Cache-Control' => 'public, max-age=2592000, immutable',
    ]);
})->name('larafire.assets.echarts');

// Browser check answer (proof of work or CAPTCHA). Signed and bound to the visitor, so it needs
// no session CSRF token; the visitor may not have a session yet.
Route::post('larafire/challenge', [\Larafire\Http\Controllers\ChallengeController::class, 'verify'])
    ->withoutMiddleware(array_values(array_filter([
        \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
        class_exists(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class) ? \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class : null,
        // Laravel 13 name.
        class_exists(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class) ? \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class : null,
    ])))
    ->middleware('throttle:30,1')
    ->name('larafire.challenge.verify');

$prefix = trim((string) config('firewall.route_prefix', 'admin'), '/');
$middleware = config('firewall.route_middleware', ['web', 'auth']);

if (! is_array($middleware)) {
    $middleware = array_values(array_filter(array_map('trim', explode(',', (string) $middleware))));
}

$middleware = array_values(array_filter($middleware, static fn ($name): bool => is_string($name) && $name !== ''));

if ($middleware === []) {
    $middleware = ['web', 'auth'];
}

$middleware[] = \Larafire\Http\Middleware\LeaveInertia::class;
$middleware[] = \Larafire\Http\Middleware\UseLarafireLocale::class;
// GUI mode off (php artisan larafire:mode cli): the admin pages answer with how to turn them on.
$middleware[] = \Larafire\Http\Middleware\EnsureGuiMode::class;

Route::middleware($middleware)
    ->prefix($prefix === '' ? 'firewall' : $prefix.'/firewall')
    ->name('admin.firewall.')
    ->group(function (): void {
        Route::get('/', FirewallDashboardController::class)->name('dashboard');
        Route::get('live-attacks', [FirewallDashboardController::class, 'liveAttacks'])->name('live-attacks');
        Route::get('manual', FirewallManualController::class)->name('manual');

        Route::get('settings', [FirewallSettingsController::class, 'index'])->name('settings.index');
        Route::post('settings', [FirewallSettingsController::class, 'update'])->name('settings.update');
        Route::get('settings/health', [FirewallSettingsController::class, 'health'])->name('settings.health');
        Route::post('settings/test-mail', [FirewallSettingsController::class, 'testMail'])->name('settings.test-mail');

        Route::get('protection', [\Larafire\Http\Controllers\FirewallProtectionController::class, 'index'])->name('protection.index');
        Route::post('protection', [\Larafire\Http\Controllers\FirewallProtectionController::class, 'update'])->name('protection.update');
        Route::post('protection/feeds', [\Larafire\Http\Controllers\FirewallProtectionController::class, 'updateFeeds'])->name('protection.feeds');
        Route::post('campaigns/block', [\Larafire\Http\Controllers\FirewallProtectionController::class, 'blockCampaign'])->name('campaigns.block');

        Route::prefix('updates')->name('updates.')->controller(FirewallUpdateController::class)->group(function (): void {
            Route::get('status', 'status')->name('status');
            Route::post('check', 'check')->name('check');
            Route::post('start', 'start')->name('start');
            Route::post('step/{step}', 'step')->whereAlpha('step')->name('step');
            Route::get('progress', 'progress')->name('progress');
            Route::get('notes', 'notes')->name('notes');
            Route::post('rollback', 'rollback')->name('rollback');
            Route::post('dismiss', 'dismiss')->name('dismiss');
        });

        Route::get('report', [FirewallReportController::class, 'show'])->name('report.show');
        Route::get('report/print', [FirewallReportController::class, 'print'])->name('report.print');
        Route::get('report/pdf', [FirewallReportController::class, 'pdf'])->name('report.pdf');
        Route::get('report/preview/{style}', [FirewallReportController::class, 'preview'])->name('report.preview')->where('style', '[a-z]+');
        Route::post('report/send', [FirewallReportController::class, 'send'])->name('report.send');

        Route::delete('logs/clear', [FirewallLogController::class, 'destroyAll'])->name('logs.clear');
        Route::get('logs/export', [FirewallLogController::class, 'export'])->name('logs.export');
        Route::post('logs/status', [FirewallLogController::class, 'status'])->name('logs.bulk-status');
        Route::post('logs/{log}/status', [FirewallLogController::class, 'status'])->name('logs.status');
        Route::post('logs/{log}/false-positive', [FirewallLogController::class, 'falsePositive'])->name('logs.false-positive');
        Route::get('audit', [\Larafire\Http\Controllers\FirewallAuditController::class, 'index'])->name('audit.index');
        Route::post('lockdown', [\Larafire\Http\Controllers\FirewallLockdownController::class, 'update'])->name('lockdown');
        Route::post('settings/test-alert', [FirewallSettingsController::class, 'testAlert'])->name('settings.test-alert');
        Route::get('settings/backup', [FirewallSettingsController::class, 'backup'])->name('settings.backup');
        Route::post('settings/restore', [FirewallSettingsController::class, 'restore'])->name('settings.restore');
        Route::post('settings/api-token', [FirewallSettingsController::class, 'apiToken'])->name('settings.api-token');
        Route::post('settings/mcp', [FirewallSettingsController::class, 'mcp'])->name('settings.mcp');
        Route::resource('logs', FirewallLogController::class)->only(['index', 'show', 'destroy']);

        Route::post('ips/quick-block', [FirewallIpController::class, 'quickBlock'])->name('ips.quick-block');
        Route::get('ip-history', [\Larafire\Http\Controllers\FirewallIpHistoryController::class, 'index'])->name('ip-history.index');
        Route::resource('ips', FirewallIpController::class)->except(['show']);

        Route::post('rules/generate-defaults', [FirewallRuleController::class, 'generateDefaults'])
            ->name('rules.generate-defaults');
        Route::post('rules/{rule}/toggle', [FirewallRuleController::class, 'toggle'])
            ->name('rules.toggle');
        Route::post('rules/bulk', [FirewallRuleController::class, 'bulk'])->name('rules.bulk');
        Route::get('rules/export', [FirewallRuleController::class, 'export'])->name('rules.export');
        Route::post('rules/import', [FirewallRuleController::class, 'import'])->name('rules.import');
        Route::post('rules/crs/import', [\Larafire\Http\Controllers\FirewallRuleSourceController::class, 'crsImport'])->name('rules.crs.import');
        Route::post('rules/crs/settings', [\Larafire\Http\Controllers\FirewallRuleSourceController::class, 'crsSettings'])->name('rules.crs.settings');
        Route::delete('rules/crs', [\Larafire\Http\Controllers\FirewallRuleSourceController::class, 'crsRemove'])->name('rules.crs.remove');
        Route::post('rules/feed', [\Larafire\Http\Controllers\FirewallRuleSourceController::class, 'feedSave'])->name('rules.feed.save');
        Route::post('rules/feed/pull', [\Larafire\Http\Controllers\FirewallRuleSourceController::class, 'feedPull'])->name('rules.feed.pull');
        Route::post('rules/{rule}/restore/{audit}', [FirewallRuleController::class, 'restore'])
            ->whereNumber('audit')->name('rules.restore');
        Route::resource('rules', FirewallRuleController::class)->except(['show']);
    });
