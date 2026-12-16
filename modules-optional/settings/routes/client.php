<?php

declare(strict_types=1);

/**
 * Settings module, authenticated client routes (user preferences). The provider applies /api/v1/client, auth:api and active.
 */

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\Controllers\Client\SettingController;

Route::middleware(['geo.context'])->group(function () {
    Route::controller(SettingController::class)->prefix('settings')->name('client.settings.')->group(function () {
        Route::get('/', 'show')->name('view');
        Route::put('/', 'update')->name('update');
    });
});
