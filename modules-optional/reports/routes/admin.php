<?php

declare(strict_types=1);

/** Reports, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\Reports\Http\Controllers\Admin\ReportController;

Route::controller(ReportController::class)->prefix('reports')->name('admin.reports.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{report}', 'show')->whereNumber('report')->name('show');
    Route::post('{report}/decision', 'decide')->whereNumber('report')->name('decide');
    Route::post('{report}/restore-content', 'restoreContent')->whereNumber('report')->name('restore-content');
});
