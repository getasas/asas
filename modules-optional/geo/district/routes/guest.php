<?php

declare(strict_types=1);

/**
 * geo-district module, public lookup (no auth). The provider applies /api/v1/client.
 */

use Illuminate\Support\Facades\Route;
use Modules\GeoDistrict\Http\Controllers\Client\DistrictController;

Route::middleware(['geo.context'])->group(function () {
    Route::get('districts', [DistrictController::class, 'index'])->name('client.geo.districts');
});
