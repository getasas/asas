<?php

declare(strict_types=1);

/**
 * Media module routes: the logged-in user's own media, under /api/v1/media with the same `api` group
 * (rate limit included) as every API route. Logged in with the `client` route group; absent when no
 * layer defines it.
 *
 * Primary client upload: POST /api/v1/client/upload (GeneralController)
 */

use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;
use Modules\Media\Http\Controllers\MediaUploadController;

$client = RouteGroups::middleware('client');

if ($client !== null) {
    Route::prefix('api/v1/media')->middleware(['api', 'set_locale', 'cors', ...$client])->name('shared.media.')->group(function () {
        Route::get('/', [MediaUploadController::class, 'index'])->name('index');
        Route::post('/', [MediaUploadController::class, 'store'])->name('store');
        Route::delete('/{media_id}', [MediaUploadController::class, 'destroy'])->name('destroy');
    });
}
