<?php

declare(strict_types=1);

/** Offers, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\Offers\Http\Controllers\Admin\OfferController;

Route::controller(OfferController::class)->prefix('offers')->name('admin.offers.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{offer}', 'show')->whereNumber('offer')->name('show');
    Route::post('{offer}/approve', 'approve')->whereNumber('offer')->name('approve');
    Route::post('{offer}/reject', 'reject')->whereNumber('offer')->name('reject');
    Route::post('{offer}/disable', 'disable')->whereNumber('offer')->name('disable');
    Route::post('{offer}/enable', 'enable')->whereNumber('offer')->name('enable');
});
