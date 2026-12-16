<?php

declare(strict_types=1);

/**
 * Sliders module, public route (no auth). The provider applies /api/v1/client.
 */

use Illuminate\Support\Facades\Route;
use Modules\Sliders\Http\Controllers\Client\SliderController;

Route::middleware(['geo.context'])->group(function () {
    Route::get('sliders', [SliderController::class, 'index'])->name('client.content.sliders');
});
