<?php

declare(strict_types=1);

/**
 * Sign-in and profile of the extra app user types (option identity.user-types), one set per type, loaded under
 * /api/v1. The same controllers as the client's; the route name tells which type a request is for, and the api
 * guard refuses every other type (App\Support\Auth\TypeAccess). `register` only for a type that signs up itself.
 * With no extra type there is no route here. Staff types sign in at admin/auth/login.
 */

use App\Http\Controllers\Api\V1\Client\ProfileController;
use App\Http\Controllers\Api\V1\Shared\AuthController;
use App\Support\Auth\SignInPolicy;
use App\Support\Auth\UserTypes;
use Illuminate\Support\Facades\Route;

foreach (UserTypes::app() as $type) {
    Route::controller(AuthController::class)->prefix("{$type}/auth")->name("{$type}.auth.")->group(function () use ($type) {
        Route::post('login', 'login')->name('login');

        if (SignInPolicy::codeLoginRoutes()) {
            Route::post('login-code', 'requestLoginCode')->name('login-code');
            Route::post('login-code/verify', 'verifyLoginCode')->name('login-code.verify');
        }

        if (UserTypes::createdBy($type) === UserTypes::SELF) {
            Route::post('register', 'register')->name('register');
        }

        Route::post('verify', 'verify')->name('verify');
        Route::post('resend-code', 'resendCode')->name('resend');
        Route::post('forgot-password', 'forgotPassword')->name('forgot');
        Route::post('reset-password', 'resetPassword')->name('reset');

        Route::post('logout', 'logout')->name('logout')->middleware(['auth:api', 'active']);
        # Not behind auth:api, as for the client: an expired access token is refreshed here.
        Route::post('refresh', 'refresh')->name('refresh')->middleware(['active']);
    });

    Route::middleware(['auth:api', 'active', 'geo.context'])->group(function () use ($type) {
        Route::controller(ProfileController::class)->prefix("{$type}/profile")->name("{$type}.profile.")->group(function () {
            Route::get('/', 'show')->name('view');
            Route::put('/', 'update')->name('update');
            Route::post('contact', 'changeContact')->name('contact');
            Route::post('contact/confirm', 'confirmContact')->name('contact.confirm');
            Route::delete('/', 'deleteAccount')->name('delete');
        });
    });
}
