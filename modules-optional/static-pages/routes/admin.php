<?php

declare(strict_types=1);

/**
 * Static pages module, admin routes. The provider applies /api/v1/admin and
 * auth:api + active + rbac.auto, so permissions come from the route names.
 */

use Illuminate\Support\Facades\Route;
use Modules\StaticPages\Http\Controllers\Admin\FAQController;
use Modules\StaticPages\Http\Controllers\Admin\StaticPageController;

Route::apiResource('faqs', FAQController::class)->names('admin.faqs');
Route::apiResource('pages', StaticPageController::class)->names('admin.pages');
