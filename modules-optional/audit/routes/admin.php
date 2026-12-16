<?php

declare(strict_types=1);

/**
 * Audit module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\Audit\Http\Controllers\Admin\AuditLogController;

Route::get('audit-logs', [AuditLogController::class, 'index'])->name('admin.audit-logs.index');
