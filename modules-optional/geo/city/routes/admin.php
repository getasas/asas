<?php

declare(strict_types=1);

/**
 * geo-city module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\GeoCity\Http\Controllers\Admin\CityController;

Route::apiResource('cities', CityController::class)->names('admin.cities');
