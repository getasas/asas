<?php

declare(strict_types=1);

/**
 * Static pages module, public routes (no auth). The provider applies /api/v1/client.
 */

use Illuminate\Support\Facades\Route;
use Modules\StaticPages\Http\Controllers\Client\ContentController;

Route::middleware(['geo.context'])->group(function () {
    Route::controller(ContentController::class)->name('client.content.')->group(function () {
        Route::get('faqs', 'faqs')->name('faqs');
        Route::get('pages/{type}', 'page')->name('page');
    });
});
