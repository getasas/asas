<?php

declare(strict_types=1);

/** The published text, needed before sign-up: loaded under /api/v1/client with no auth. */

use Illuminate\Support\Facades\Route;
use Modules\Consent\Http\Controllers\Client\ConsentController;

Route::get('consent/documents', [ConsentController::class, 'documents'])->name('client.consent.documents');
