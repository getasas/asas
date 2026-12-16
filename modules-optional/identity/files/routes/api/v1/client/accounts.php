<?php

declare(strict_types=1);

/**
 * Client API routes of the identity module (logged-in users): token refresh, logout, profile, email or phone change.
 * Loaded under /api/v1/client.
 */

use App\Http\Controllers\Api\V1\Client\ProfileController;
use App\Http\Controllers\Api\V1\Shared\AuthController;
use Illuminate\Support\Facades\Route;

# ── Client Auth (protected) ───────────────────────────────────────────────────

Route::controller(AuthController::class)->prefix('auth')->name('client.auth.')->group(function () {
    Route::post('logout', 'logout')->name('logout')->middleware(['auth:api', 'active']);

    # Not behind auth:api: an EXPIRED access token is refreshed here inside the refresh window. The service
    # checks the signature, the window, the blacklist, the token version and that the account is active.
    Route::post('refresh', 'refresh')->name('refresh')->middleware(['active']);
});

# ── Profile ───────────────────────────────────────────────────────────────────

Route::middleware(['auth:api', 'active', 'geo.context'])->group(function () {
    Route::controller(ProfileController::class)->prefix('profile')->name('client.profile.')->group(function () {
        Route::get('/', 'show')->name('view');
        Route::put('/', 'update')->name('update');
        # Email or phone change: a code goes to the new address, the change applies when it is confirmed.
        Route::post('contact', 'changeContact')->name('contact');
        Route::post('contact/confirm', 'confirmContact')->name('contact.confirm');
        Route::delete('/', 'deleteAccount')->name('delete');
    });
});
