<?php

declare(strict_types=1);

/** Public, no login, under /api/v1/client. Throttled: it is open to the world. */

use Illuminate\Support\Facades\Route;
use Modules\Offers\Http\Controllers\Client\OfferController;

Route::get('offers', [OfferController::class, 'index'])->middleware('throttle:60,1')->name('client.offers.index');
