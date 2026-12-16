<?php

declare(strict_types=1);

/** Subscriptions, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\Subscriptions\Http\Controllers\Admin\PlanController;
use Modules\Subscriptions\Http\Controllers\Admin\SubscriptionController;

Route::controller(PlanController::class)->prefix('subscription-plans')->name('admin.subscription-plans.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{plan}', 'show')->whereNumber('plan')->name('show');
    Route::put('{plan}', 'update')->whereNumber('plan')->name('update');
});

Route::controller(SubscriptionController::class)->prefix('subscriptions')->name('admin.subscriptions.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{subscription}', 'show')->whereNumber('subscription')->name('show');
    Route::post('{subscription}/cancel', 'cancel')->whereNumber('subscription')->name('cancel');
});
