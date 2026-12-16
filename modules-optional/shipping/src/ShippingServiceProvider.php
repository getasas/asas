<?php

declare(strict_types=1);

namespace Modules\Shipping;

use App\Support\Modules\ModelRelations;
use App\Support\Modules\ModuleServiceProvider;
use Modules\Geo\Models\Country;
use Modules\GeoCity\Models\City;
use Modules\Shipping\Models\ShippingZone;

class ShippingServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'shipping';
    }

    public function boot(): void
    {
        parent::boot();

        # A country owns its zones; a city points at its zone (cities.shipping_zone_id is added by this module).
        ModelRelations::add(Country::class, 'shippingZones', fn (Country $country) => $country->hasMany(ShippingZone::class));
        ModelRelations::add(City::class, 'shippingZone', fn (City $city) => $city->belongsTo(ShippingZone::class, 'shipping_zone_id'));
    }
}
