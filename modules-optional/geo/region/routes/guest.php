<?php

declare(strict_types=1);

/**
 * geo-region module, public lookup (no auth). The provider applies /api/v1/client.
 */

use Illuminate\Support\Facades\Route;
use Modules\GeoRegion\Http\Controllers\Client\RegionController;

Route::middleware(['geo.context'])->group(function () {
    Route::get('regions', [RegionController::class, 'index'])->name('client.geo.regions');
});
