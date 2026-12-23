<?php

use Illuminate\Support\Facades\Route;
use Larafire\Http\Controllers\FirewallApiController;
use Larafire\Http\Middleware\AuthenticateFirewallApi;

/*
|--------------------------------------------------------------------------
| LaraFire management API
|--------------------------------------------------------------------------
|
| JSON endpoints under firewall.api.prefix (default /api/firewall), with a Bearer token made in
| Settings → Management API (or FIREWALL_API_TOKEN). The app's own Bearer tokens (Sanctum,
| Passport, JWT) are tried first: see Larafire\Support\HostApiTokens.
|
*/

$notFound = static fn () => response()->json(['message' => 'Not found.'], 404);

Route::middleware([AuthenticateFirewallApi::class])
    ->prefix(trim((string) config('firewall.api.prefix', 'api/firewall'), '/'))
    ->name('larafire.api.')
    ->group(function () use ($notFound): void {
        Route::get('/', [FirewallApiController::class, 'index'])->name('index');
        Route::get('status', [FirewallApiController::class, 'status'])->name('status');

        Route::get('settings', [FirewallApiController::class, 'settings'])->name('settings');
        Route::patch('settings', [FirewallApiController::class, 'updateSettings'])->name('settings.update');
        Route::get('settings/{key}', [FirewallApiController::class, 'setting'])->where('key', '[A-Za-z0-9_.\-]+')->name('settings.show');
        Route::put('settings/{key}', [FirewallApiController::class, 'updateSetting'])->where('key', '[A-Za-z0-9_.\-]+')->name('settings.set');

        Route::get('modes', [FirewallApiController::class, 'modes'])->name('modes');
        Route::put('modes', [FirewallApiController::class, 'updateModes'])->name('modes.update');
        Route::post('lockdown', [FirewallApiController::class, 'lockdown'])->name('lockdown');

        Route::get('logs', [FirewallApiController::class, 'logs'])->name('logs');
        Route::get('logs/{log}', [FirewallApiController::class, 'showLog'])->whereNumber('log')->missing($notFound)->name('logs.show');
        Route::patch('logs/{log}', [FirewallApiController::class, 'updateLog'])->whereNumber('log')->missing($notFound)->name('logs.update');
        Route::delete('logs/{log}', [FirewallApiController::class, 'deleteLog'])->whereNumber('log')->missing($notFound)->name('logs.delete');

        Route::get('ips', [FirewallApiController::class, 'ips'])->name('ips');
        Route::post('ips/block', [FirewallApiController::class, 'block'])->name('ips.block');
        Route::post('ips/unblock', [FirewallApiController::class, 'unblock'])->name('ips.unblock');
        Route::post('ips/allow', [FirewallApiController::class, 'allow'])->name('ips.allow');
        Route::post('ips/unallow', [FirewallApiController::class, 'unallow'])->name('ips.unallow');

        Route::get('rules', [FirewallApiController::class, 'rules'])->name('rules');
        Route::post('rules', [FirewallApiController::class, 'storeRule'])->name('rules.store');
        Route::get('rules/{rule}', [FirewallApiController::class, 'showRule'])->whereNumber('rule')->missing($notFound)->name('rules.show');
        Route::put('rules/{rule}', [FirewallApiController::class, 'updateRule'])->whereNumber('rule')->missing($notFound)->name('rules.update');
        Route::delete('rules/{rule}', [FirewallApiController::class, 'deleteRule'])->whereNumber('rule')->missing($notFound)->name('rules.delete');
        Route::post('rules/{rule}/toggle', [FirewallApiController::class, 'toggleRule'])->whereNumber('rule')->missing($notFound)->name('rules.toggle');

        Route::post('report/send', [FirewallApiController::class, 'sendReport'])->name('report.send');
        Route::get('audit', [FirewallApiController::class, 'audit'])->name('audit');

        // MCP server (Streamable HTTP) for AI assistants: same tokens, per-tool permissions.
        Route::match(['GET', 'POST', 'DELETE'], 'mcp', \Larafire\Http\Controllers\FirewallMcpController::class)->name('mcp');
    });
