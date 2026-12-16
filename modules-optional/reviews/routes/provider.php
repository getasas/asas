<?php

declare(strict_types=1);

/**
 * The provider's side, under /api/v1/provider/{provider} (loaded only when the providers module is installed).
 *   reviews.reply  owner and manager (added to the manager role by this module's provider)
 */

use Illuminate\Support\Facades\Route;
use Modules\Reviews\Http\Controllers\Provider\ReviewController;

Route::get('reviews', [ReviewController::class, 'index'])->middleware('provider.can:reviews.reply')->name('provider.reviews.index');
Route::post('reviews/{review}/reply', [ReviewController::class, 'reply'])->whereNumber('review')->middleware('provider.can:reviews.reply')->name('provider.reviews.reply');
