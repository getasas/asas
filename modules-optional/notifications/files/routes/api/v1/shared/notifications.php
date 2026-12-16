<?php

declare(strict_types=1);

/**
 * API routes of the notifications layer for every logged-in user (admin and client). Loaded under /api/v1,
 * and only when a layer defines the client route group (identity); that group's middleware (logged in and
 * active) is the one every logged-in user passes, admins included.
 */

use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Shared\NotificationController;

$client = RouteGroups::middleware('client');

if ($client !== null) {
    Route::middleware($client)->group(function () {
        Route::controller(NotificationController::class)->prefix('notifications')->name('shared.notifications.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{id}', 'show')->name('show');
            Route::delete('/{id}', 'destroy')->name('destroy');
            Route::post('/mark-all-read', 'markAllRead')->name('mark-all-read');
            Route::delete('/clear-all', 'clearAll')->name('clear-all');
        });
    });
}
