<?php

declare(strict_types=1);

/** Reviews, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\Reviews\Http\Controllers\Admin\CriterionController;
use Modules\Reviews\Http\Controllers\Admin\ReviewController;

Route::controller(ReviewController::class)->prefix('reviews')->name('admin.reviews.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{review}', 'show')->whereNumber('review')->name('show');
    Route::post('{review}/hide', 'hide')->whereNumber('review')->name('hide');
    Route::post('{review}/unhide', 'unhide')->whereNumber('review')->name('unhide');
    Route::post('{review}/approve', 'approve')->whereNumber('review')->name('approve');
});

Route::controller(CriterionController::class)->prefix('review-criteria')->name('admin.review-criteria.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::put('{criterion}', 'update')->whereNumber('criterion')->name('update');
});
