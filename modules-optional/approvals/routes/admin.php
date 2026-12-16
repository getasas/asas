<?php

declare(strict_types=1);

/**
 * Approvals admin routes. Loaded by the module provider under /api/v1/admin with the admin group's
 * middleware (rbac.auto), only when the admin module defines that group: the route name is the permission.
 */

use Illuminate\Support\Facades\Route;
use Modules\Approvals\Http\Controllers\Admin\ApprovalController;

Route::controller(ApprovalController::class)->prefix('approvals')->name('admin.approvals.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{approval}', 'show')->whereNumber('approval')->name('show');
    Route::post('/{approval}/approve', 'approve')->whereNumber('approval')->name('approve');
    Route::post('/{approval}/reject', 'reject')->whereNumber('approval')->name('reject');
});
