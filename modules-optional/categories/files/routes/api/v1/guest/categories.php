<?php

declare(strict_types=1);

/**
 * Public list of a project's lookup lists, loaded under /api/v1/client with no sign-in (a sign-up form or a
 * guest home screen reads its lists). Active items only, public fields only; the `api` rate limit applies.
 */

use App\Http\Controllers\Api\V1\Client\CategoryController;
use Illuminate\Support\Facades\Route;

Route::get('categories', [CategoryController::class, 'index'])->name('client.categories.index');
