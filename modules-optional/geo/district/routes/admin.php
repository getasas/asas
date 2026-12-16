<?php

declare(strict_types=1);

/**
 * geo-district module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\GeoDistrict\Http\Controllers\Admin\DistrictController;

Route::apiResource('districts', DistrictController::class)->names('admin.districts');
