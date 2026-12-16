<?php

declare(strict_types=1);

/** The user's side, loaded under /api/v1/client with the client group's auth (identity). Never gated. */

use Illuminate\Support\Facades\Route;
use Modules\Consent\Http\Controllers\Client\ConsentController;

Route::controller(ConsentController::class)->prefix('consent')->name('client.consent.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('accept', 'accept')->name('accept');
});
