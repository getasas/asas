<?php

declare(strict_types=1);

/**
 * Shipping module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\Shipping\Http\Controllers\Admin\ShippingZoneController;

Route::apiResource('shipping-zones', ShippingZoneController::class)->names('admin.shipping-zones');
