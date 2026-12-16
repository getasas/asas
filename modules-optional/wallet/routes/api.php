<?php

declare(strict_types=1);

/**
 * Wallet module routes. Registered from the provider with the same prefix and middleware
 * as routes/api/v1/*, so PermissionSync sees `admin.wallet.adjust` under rbac.auto.
 * Logged-in groups come from the layers that own them (RouteGroups); a group nobody defines is not loaded.
 */

use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;
use Modules\Wallet\Http\Controllers\Admin\WalletAdjustController;
use Modules\Wallet\Http\Controllers\Client\WalletController;

Route::prefix('api/v1')->middleware(['api', 'set_locale', 'cors'])->group(function () {

    $client = RouteGroups::middleware('client');

    if ($client !== null) {
        Route::prefix('client')->middleware($client)->group(function () {
            Route::controller(WalletController::class)->prefix('wallet')->name('client.wallet.')->group(function () {
                Route::get('/', 'balance')->name('balance');
                Route::get('/transactions', 'transactions')->name('transactions');
            });
        });
    }

    $admin = RouteGroups::middleware('admin');

    if ($admin !== null) {
        Route::prefix('admin')->middleware($admin)->group(function () {
            Route::post('users/{user}/wallet/adjust', WalletAdjustController::class)
                ->middleware('idempotency:required')
                ->name('admin.wallet.adjust');
        });
    }
});
