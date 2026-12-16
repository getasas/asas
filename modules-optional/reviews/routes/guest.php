<?php

declare(strict_types=1);

/** Public, no login, under /api/v1/client (the same place as the other guest routes). Throttled: it is open to the world. */

use Illuminate\Support\Facades\Route;
use Modules\Reviews\Http\Controllers\Guest\ReviewController;

Route::controller(ReviewController::class)->prefix('reviews')->middleware('throttle:60,1')->name('client.reviews.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('criteria', 'criteria')->name('criteria');
});
