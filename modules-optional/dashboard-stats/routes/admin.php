<?php

declare(strict_types=1);

/** Dashboard numbers, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\DashboardStats\Http\Controllers\Admin\StatsController;

Route::get('stats', [StatsController::class, 'index'])->name('admin.stats.index');
Route::get('stats/money', [StatsController::class, 'money'])->name('admin.stats.money');
