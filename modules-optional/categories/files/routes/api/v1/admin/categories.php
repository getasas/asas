<?php

declare(strict_types=1);

/**
 * Admin API routes of the categories layer. Loaded under /api/v1/admin, and only when the admin
 * layer defines its route group.
 */

use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;

$admin = RouteGroups::middleware('admin');

if ($admin !== null) {
    Route::middleware($admin)->group(function () {
        # Before the resource: `kinds` and `reorder` are not item ids.
        Route::get('categories/kinds', [CategoryController::class, 'kinds'])->name('admin.categories.kinds');
        Route::put('categories/reorder', [CategoryController::class, 'reorder'])->name('admin.categories.reorder');
        Route::apiResource('categories', CategoryController::class)->names('admin.categories');
    });
}
