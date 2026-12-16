<?php

declare(strict_types=1);

/** The customer's side, loaded under /api/v1/client with the client group's auth (identity). */

use Illuminate\Support\Facades\Route;
use Modules\Bookings\Http\Controllers\Client\BookingController;

Route::controller(BookingController::class)->prefix('bookings')->name('client.bookings.')->group(function () {
    Route::get('services', 'services')->name('services');
    Route::get('slots', 'slots')->name('slots');
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{booking}', 'showOne')->whereNumber('booking')->name('show');
    Route::post('{booking}/cancel', 'cancel')->whereNumber('booking')->name('cancel');
});
