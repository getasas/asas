<?php

declare(strict_types=1);

/**
 * The provider's side, under /api/v1/provider/{provider}.
 *   offers.manage  owner and manager (added to the manager role by this module's provider)
 */

use Illuminate\Support\Facades\Route;
use Modules\Offers\Http\Controllers\Provider\OfferController;

Route::controller(OfferController::class)->prefix('offers')->name('provider.offers.')->middleware('provider.can:offers.manage')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{offer}', 'show')->whereNumber('offer')->name('show');
    Route::put('{offer}', 'update')->whereNumber('offer')->name('update');
    Route::delete('{offer}', 'destroy')->whereNumber('offer')->name('destroy');
});
