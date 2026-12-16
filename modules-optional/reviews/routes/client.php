<?php

declare(strict_types=1);

/** The author's side, loaded under /api/v1/client with the client group's auth (identity). */

use Illuminate\Support\Facades\Route;
use Modules\Reviews\Http\Controllers\Client\ReviewController;

Route::controller(ReviewController::class)->prefix('reviews')->name('client.reviews.')->group(function () {
    Route::get('mine', 'mine')->name('mine');
    Route::post('/', 'store')->name('store');
    Route::put('{review}', 'update')->whereNumber('review')->name('update');
    Route::delete('{review}', 'destroy')->whereNumber('review')->name('destroy');
});
