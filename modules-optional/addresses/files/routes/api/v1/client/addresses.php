<?php

declare(strict_types=1);

/**
 * Client API routes of the addresses layer. Loaded under /api/v1/client, and only when a layer
 * defines the client route group (identity).
 */

use App\Http\Controllers\Api\V1\Client\AddressController;
use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;

$client = RouteGroups::middleware('client');

if ($client !== null) {
    Route::middleware([...$client, 'geo.context'])->group(function () {
        Route::apiResource('addresses', AddressController::class)->names('client.addresses');
        Route::post('addresses/{address}/default', [AddressController::class, 'setDefault'])->name('client.addresses.default');
    });
}
