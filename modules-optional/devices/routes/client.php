<?php

declare(strict_types=1);

/**
 * Devices module, authenticated client routes. The provider applies /api/v1/client, auth:api and active.
 */

use Illuminate\Support\Facades\Route;
use Modules\Devices\Http\Controllers\Client\DeviceController;

Route::middleware(['geo.context'])->group(function () {
    Route::controller(DeviceController::class)->prefix('notifications')->name('client.notifications.')->group(function () {
        Route::post('/device', 'register')->name('device');
    });
});
