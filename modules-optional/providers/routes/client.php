<?php

declare(strict_types=1);

/**
 * Providers, client side: loaded by the module provider under /api/v1/client with the client group's middleware
 * (auth:api + active). A client applies to become a provider and sees the providers and invitations that are theirs.
 */

use Illuminate\Support\Facades\Route;
use Modules\Providers\Http\Controllers\Client\ApplicationController;
use Modules\Providers\Http\Controllers\Client\InviteController;

Route::post('provider-applications', [ApplicationController::class, 'store'])->name('client.provider-applications.store');
Route::get('providers', [ApplicationController::class, 'index'])->name('client.providers.index');

Route::controller(InviteController::class)->prefix('provider-invites')->name('client.provider-invites.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('accept', 'acceptToken')->middleware('throttle:10,1')->name('accept-token');
    Route::post('{invite}/accept', 'accept')->whereNumber('invite')->middleware('throttle:10,1')->name('accept');
});
