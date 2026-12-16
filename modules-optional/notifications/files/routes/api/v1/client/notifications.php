<?php

declare(strict_types=1);

/**
 * Client API routes of the notifications layer. Loaded under /api/v1/client, and only when a layer
 * defines the client route group (identity).
 */

use App\Http\Controllers\Api\V1\Client\NotificationController;
use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;

$client = RouteGroups::middleware('client');

if ($client !== null) {
    Route::middleware([...$client, 'geo.context'])->group(function () {
        Route::controller(NotificationController::class)->prefix('notifications')->name('client.notifications.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/read', 'markRead')->name('read');
            Route::put('/preferences', 'preferences')->name('preferences');
        });
    });
}
