<?php

declare(strict_types=1);

/** Bookings, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\Bookings\Http\Controllers\Admin\BookingController;

Route::controller(BookingController::class)->prefix('bookings')->name('admin.bookings.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{booking}', 'show')->whereNumber('booking')->name('show');
    Route::post('{booking}/cancel', 'cancel')->whereNumber('booking')->name('cancel');
});
