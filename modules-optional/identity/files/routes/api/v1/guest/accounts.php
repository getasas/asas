<?php

declare(strict_types=1);

/**
 * Public API routes of the identity module: login, register, verify, password reset.
 * Loaded under /api/v1/client, no auth.
 */

use App\Http\Controllers\Api\V1\Shared\AuthController;
use App\Support\Auth\SignInPolicy;
use Illuminate\Support\Facades\Route;

Route::controller(AuthController::class)->prefix('auth')->name('client.auth.')->group(function () {
    Route::post('login', 'login')->name('login');

    # Sign-in by a one-time code: with sign-up by code, or with the code-signin option on.
    if (SignInPolicy::codeLoginRoutes()) {
        Route::post('login-code', 'requestLoginCode')->name('login-code');
        Route::post('login-code/verify', 'verifyLoginCode')->name('login-code.verify');
    }

    Route::post('register', 'register')->name('register');
    Route::post('verify', 'verify')->name('verify');
    Route::post('resend-code', 'resendCode')->name('resend');
    Route::post('forgot-password', 'forgotPassword')->name('forgot');
    Route::post('reset-password', 'resetPassword')->name('reset');
});
