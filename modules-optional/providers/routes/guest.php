<?php

declare(strict_types=1);

/**
 * The public provider directory, under /api/v1/client with no login (the same place as the other guest routes), so a
 * customer finds the `provider_id` that services, slots and bookings need. It is not `client/providers`, which is the
 * signed-in user's own memberships. Throttled: it is open to the world.
 */

use Illuminate\Support\Facades\Route;
use Modules\Providers\Http\Controllers\Guest\DirectoryController;

Route::controller(DirectoryController::class)->prefix('provider-directory')->middleware('throttle:60,1')->name('client.provider-directory.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{provider}', 'show')->whereNumber('provider')->name('show');
});
