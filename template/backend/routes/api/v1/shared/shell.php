<?php

declare(strict_types=1);

/**
 * Public API routes of the shell: health and bootstrap config. Loaded under /api/v1.
 */

use App\Http\Controllers\Api\V1\Shared\BootstrapController;
use App\Http\Controllers\Api\V1\Shared\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('health', [HealthController::class, 'index'])->name('shared.health.index');
Route::get('config/bootstrap', [BootstrapController::class, 'index'])->name('shared.config.bootstrap');
