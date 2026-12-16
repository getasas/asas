<?php

declare(strict_types=1);

/** The paying user's side, loaded under /api/v1/client with the client group's auth (identity). */

use Illuminate\Support\Facades\Route;
use Modules\Subscriptions\Http\Controllers\Client\SubscriptionController;

Route::controller(SubscriptionController::class)->prefix('subscriptions')->name('client.subscriptions.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{subscription}', 'show')->whereNumber('subscription')->name('show');
    Route::post('{subscription}/pay', 'pay')->whereNumber('subscription')->name('pay');
    Route::post('{subscription}/cancel', 'cancel')->whereNumber('subscription')->name('cancel');
    Route::post('{subscription}/resume', 'resume')->whereNumber('subscription')->name('resume');
    Route::post('{subscription}/change-plan', 'changePlan')->whereNumber('subscription')->name('change-plan');
});
