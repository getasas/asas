<?php

declare(strict_types=1);

/**
 * Geo module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\Geo\Http\Controllers\Admin\CountryController;

Route::apiResource('countries', CountryController::class)->names('admin.countries');
