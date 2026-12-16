<?php

declare(strict_types=1);

namespace Modules\Shipping\Http\Controllers\Admin;

use App\Core\Controller\BaseCRUDController;
use Modules\Shipping\Http\Requests\ShippingZoneRequest;
use Modules\Shipping\Http\Resources\ShippingZoneDetailsResource;
use Modules\Shipping\Http\Resources\ShippingZoneResource;
use Modules\Shipping\Models\ShippingZone;
use Modules\Shipping\Services\ShippingZoneService;

/**
 * Admin shipping zone management — config-driven.
 */
class ShippingZoneController extends BaseCRUDController
{
    public function __construct(ShippingZoneService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => ShippingZone::class,
            'with'          => ['translations', 'country.translations'],
            'load'          => ['translations', 'country.translations', 'cities.translations'],
            'storeRequest'  => ShippingZoneRequest::class,
            'updateRequest' => ShippingZoneRequest::class,
            'indexResource' => ShippingZoneResource::class,
            'showResource'  => ShippingZoneDetailsResource::class,
        ]);
    }
}
