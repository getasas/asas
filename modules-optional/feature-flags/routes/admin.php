<?php

declare(strict_types=1);

/**
 * Feature flags module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\FeatureFlags\Http\Controllers\Admin\FeatureFlagController;

Route::controller(FeatureFlagController::class)->prefix('feature-flags')->name('admin.feature-flags.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('create');
    Route::put('/{id}', 'update')->name('update');
    Route::delete('/{id}', 'destroy')->name('delete');
    Route::post('/{id}/toggle', 'toggle')->name('toggle');
});
