<?php

declare(strict_types=1);

/**
 * geo-region module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\GeoRegion\Http\Controllers\Admin\RegionController;

Route::apiResource('regions', RegionController::class)->names('admin.regions');
