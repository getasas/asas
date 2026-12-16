<?php

declare(strict_types=1);

/**
 * Sliders module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\Sliders\Http\Controllers\Admin\SliderController;

Route::apiResource('sliders', SliderController::class)->names('admin.sliders');
