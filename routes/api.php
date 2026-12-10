<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Firewall API Routes
|--------------------------------------------------------------------------
|
| Reserved for future API endpoints. The WAF itself applies to the api
| middleware group via firewall.all when configured.
|
*/

Route::middleware(['auth:sanctum'])->prefix('firewall')->name('firewall.')->group(function (): void {
    //
});
