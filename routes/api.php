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
| Settings → Management API (or FIREWALL_API_TOKEN). Off while no token exists.
|
*/

Route::middleware([AuthenticateFirewallApi::class])
    ->prefix(trim((string) config('firewall.api.prefix', 'api/firewall'), '/'))
    ->name('larafire.api.')
    ->group(function (): void {
        Route::get('status', [FirewallApiController::class, 'status'])->name('status');
        Route::get('logs', [FirewallApiController::class, 'logs'])->name('logs');
        Route::get('ips', [FirewallApiController::class, 'ips'])->name('ips');
        Route::post('ips/block', [FirewallApiController::class, 'block'])->name('ips.block');
        Route::post('ips/unblock', [FirewallApiController::class, 'unblock'])->name('ips.unblock');
        Route::post('lockdown', [FirewallApiController::class, 'lockdown'])->name('lockdown');
        Route::get('rules', [FirewallApiController::class, 'rules'])->name('rules');
        Route::post('rules/{rule}/toggle', [FirewallApiController::class, 'toggleRule'])->whereNumber('rule')->name('rules.toggle');
    });
