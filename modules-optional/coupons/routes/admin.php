<?php

declare(strict_types=1);

/** Coupons, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\Coupons\Http\Controllers\Admin\CouponController;

Route::controller(CouponController::class)->prefix('coupons')->name('admin.coupons.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{coupon}', 'show')->whereNumber('coupon')->name('show');
    Route::match(['put', 'patch'], '{coupon}', 'update')->whereNumber('coupon')->name('update');
    Route::delete('{coupon}', 'destroy')->whereNumber('coupon')->name('destroy');
    Route::get('{coupon}/redemptions', 'redemptions')->whereNumber('coupon')->name('redemptions');
});
