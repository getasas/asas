<?php

declare(strict_types=1);

/**
 * The provider's own banners, under /api/v1/provider/{provider} (option provider-banners).
 *   banners.manage  owner and manager (added to the manager role by this link)
 */

use Illuminate\Support\Facades\Route;
use Modules\Sliders\ProviderBanners\ProviderBannerController;

Route::controller(ProviderBannerController::class)->prefix('banners')->name('provider.banners.')->middleware('provider.can:banners.manage')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{banner}', 'show')->whereNumber('banner')->name('show');
    Route::put('{banner}', 'update')->whereNumber('banner')->name('update');
    Route::delete('{banner}', 'destroy')->whereNumber('banner')->name('destroy');
});
