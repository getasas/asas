<?php

declare(strict_types=1);

/**
 * Admin API routes of the notifications layer. Loaded under /api/v1/admin, and only when the admin
 * layer defines its route group (notifications works without admin; these screens need it).
 */

use App\Http\Controllers\Api\V1\Admin\NotificationController;
use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;

$admin = RouteGroups::middleware('admin');

if ($admin !== null) {
    Route::middleware($admin)->group(function () {
        Route::controller(NotificationController::class)->prefix('notifications')->name('admin.notifications.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/send', 'send')->name('create');
        });
    });
}
