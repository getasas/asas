<?php

declare(strict_types=1);

/**
 * Contact module, public route (no auth). The provider applies /api/v1/client.
 */

use Illuminate\Support\Facades\Route;
use Modules\Contact\Http\Controllers\Client\ContactController;

Route::post('contact', [ContactController::class, 'store'])->name('client.contact');
