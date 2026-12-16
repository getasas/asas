<?php

declare(strict_types=1);

/** Coupons, signed-in customers: loaded under /api/v1/client. Throttled, so codes cannot be guessed at speed. */

use Illuminate\Support\Facades\Route;
use Modules\Coupons\Http\Controllers\Client\CouponController;

Route::post('coupons/check', [CouponController::class, 'check'])->middleware('throttle:30,1')->name('client.coupons.check');
