<?php

declare(strict_types=1);

/**
 * geo-city module, public lookup (no auth). The provider applies /api/v1/client.
 */

use Illuminate\Support\Facades\Route;
use Modules\GeoCity\Http\Controllers\Client\CityController;

Route::middleware(['geo.context'])->group(function () {
    Route::get('cities', [CityController::class, 'index'])->name('client.geo.cities');
});
