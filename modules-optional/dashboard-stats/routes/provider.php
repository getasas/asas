<?php

declare(strict_types=1);

/**
 * A provider's own numbers, under /api/v1/provider/{provider}. The role check is `provider.can:<ability>`:
 *   work.stats      every member (staff too): counts only
 *   earnings.view   owner and manager: the money numbers
 */

use Illuminate\Support\Facades\Route;
use Modules\DashboardStats\Http\Controllers\Provider\StatsController;

Route::get('stats', [StatsController::class, 'index'])->middleware('provider.can:work.stats')->name('provider.stats.index');
Route::get('stats/money', [StatsController::class, 'money'])->middleware('provider.can:earnings.view')->name('provider.stats.money');
