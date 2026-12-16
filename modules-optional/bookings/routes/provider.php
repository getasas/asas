<?php

declare(strict_types=1);

/**
 * The provider's side, under /api/v1/provider/{provider} (the group providers' middleware gives: client auth, and the
 * role check is `provider.can:<ability>` on each route, never rbac.auto).
 *   bookings.manage  owner and manager: services and schedule
 *   work.bookings    owner, manager, staff: the day-to-day bookings work
 *   work.new         accepting a new booking (so providers.block-on-debt applies)
 */

use Illuminate\Support\Facades\Route;
use Modules\Bookings\Http\Controllers\Provider\BookingController;
use Modules\Bookings\Http\Controllers\Provider\ScheduleController;
use Modules\Bookings\Http\Controllers\Provider\ServiceController;

Route::get('booking-services', [ServiceController::class, 'index'])->middleware('provider.can:bookings.manage')->name('provider.booking-services.index');
Route::post('booking-services', [ServiceController::class, 'store'])->middleware('provider.can:bookings.manage')->name('provider.booking-services.store');
Route::put('booking-services/{service}', [ServiceController::class, 'update'])->whereNumber('service')->middleware('provider.can:bookings.manage')->name('provider.booking-services.update');
Route::delete('booking-services/{service}', [ServiceController::class, 'destroy'])->whereNumber('service')->middleware('provider.can:bookings.manage')->name('provider.booking-services.destroy');

Route::get('booking-schedule', [ScheduleController::class, 'show'])->middleware('provider.can:bookings.manage')->name('provider.booking-schedule.show');
Route::put('booking-schedule', [ScheduleController::class, 'update'])->middleware('provider.can:bookings.manage')->name('provider.booking-schedule.update');

Route::controller(BookingController::class)->prefix('bookings')->name('provider.bookings.')->group(function () {
    Route::get('/', 'index')->middleware('provider.can:work.bookings')->name('index');
    Route::get('{booking}', 'show')->whereNumber('booking')->middleware('provider.can:work.bookings')->name('show');
    Route::post('{booking}/accept', 'accept')->whereNumber('booking')->middleware('provider.can:work.new')->name('accept');
    Route::post('{booking}/reject', 'reject')->whereNumber('booking')->middleware('provider.can:work.bookings')->name('reject');
    Route::post('{booking}/cancel', 'cancel')->whereNumber('booking')->middleware('provider.can:work.bookings')->name('cancel');
    Route::post('{booking}/start', 'start')->whereNumber('booking')->middleware('provider.can:work.bookings')->name('start');
    Route::post('{booking}/complete', 'complete')->whereNumber('booking')->middleware('provider.can:work.bookings')->name('complete');
    Route::post('{booking}/no-show', 'noShow')->whereNumber('booking')->middleware('provider.can:work.bookings')->name('no-show');
});
