<?php

declare(strict_types=1);

/** The public plan list: loaded under /api/v1/client without auth. */

use Illuminate\Support\Facades\Route;
use Modules\Subscriptions\Http\Controllers\Guest\PlanController;

Route::get('plans', [PlanController::class, 'index'])->name('client.plans.index');
