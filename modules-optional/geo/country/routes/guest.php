<?php

declare(strict_types=1);

/**
 * Geo module, public lookup (no auth). The provider applies /api/v1/client.
 */

use Illuminate\Support\Facades\Route;
use Modules\Geo\Http\Controllers\Client\CountryController;

Route::middleware(['geo.context'])->group(function () {
    Route::get('countries', [CountryController::class, 'index'])->name('client.geo.countries');
});
