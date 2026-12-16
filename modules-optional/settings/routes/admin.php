<?php

declare(strict_types=1);

/**
 * Settings module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\Controllers\Admin\SettingController;

Route::controller(SettingController::class)->prefix('settings')->name('admin.settings.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('/', 'update')->name('update');
});
