<?php

declare(strict_types=1);

/**
 * Social sign-in, loaded under /api/v1/client with no login.
 */

use Illuminate\Support\Facades\Route;
use Modules\SocialLogin\Http\Controllers\SignInController;

Route::controller(SignInController::class)->prefix('auth/social')->name('client.auth.social.')->group(function () {
    Route::post('nonce', 'nonce')->name('nonce');
    Route::post('{provider}', 'store')->name('sign-in')->whereIn('provider', ['google', 'apple']);
});
