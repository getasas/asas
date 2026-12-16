<?php

declare(strict_types=1);

/** Exports, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\Exports\Http\Controllers\Admin\ExportController;

Route::controller(ExportController::class)->prefix('exports')->name('admin.exports.')->group(function () {
    Route::get('lists', 'lists')->name('lists');
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
    Route::get('{export}', 'show')->whereNumber('export')->name('show');
    Route::post('{export}/link', 'link')->whereNumber('export')->name('link');
});
