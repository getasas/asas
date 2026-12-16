<?php

declare(strict_types=1);

namespace Modules\Shipping\Services;

use App\Core\Service\BaseCRUDService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\GeoCity\Models\City;
use Modules\Shipping\Models\ShippingZone;

/**
 * Shipping zone CRUD. city_ids (optional) sets which cities the zone delivers to.
 */
class ShippingZoneService extends BaseCRUDService
{
    public function __construct()
    {
        parent::__construct(new ShippingZone);
    }

    public function beforeSave(Request $request, Model $model): mixed
    {
        return $request->safe()->except(['media', 'city_ids']);
    }

    public function syncRelations(Request $request, Model $model): void
    {
        if (! $request->has('city_ids')) {
            return;
        }

        $ids = array_map('intval', (array) $request->input('city_ids', []));

        City::where('shipping_zone_id', $model->getKey())->whereNotIn('id', $ids)->update(['shipping_zone_id' => null]);
        City::whereIn('id', $ids)->update(['shipping_zone_id' => $model->getKey()]);
    }
}
