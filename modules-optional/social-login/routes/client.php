<?php

declare(strict_types=1);

/**
 * The signed-in user's provider accounts, loaded under /api/v1/client with auth:api and active.
 */

use Illuminate\Support\Facades\Route;
use Modules\SocialLogin\Http\Controllers\AccountController;

Route::controller(AccountController::class)->prefix('profile/social')->name('client.profile.social.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('nonce', 'nonce')->name('nonce');
    Route::post('{provider}', 'store')->name('link')->whereIn('provider', ['google', 'apple']);
    Route::delete('{provider}', 'destroy')->name('unlink')->whereIn('provider', ['google', 'apple']);
});
