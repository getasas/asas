<?php

declare(strict_types=1);

namespace Modules\GeoCity;

use App\Support\Modules\ModelRelations;
use App\Support\Modules\ModuleServiceProvider;
use Modules\Geo\Models\Country;
use Modules\GeoCity\Links\AddressLink;
use Modules\GeoCity\Links\RegionLink;
use Modules\GeoCity\Models\City;

class GeoCityServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'geo-city';
    }

    public function boot(): void
    {
        parent::boot();

        ModelRelations::add(Country::class, 'cities', fn (Country $country) => $country->hasMany(City::class));
        # Present only when addresses is installed too (copied from links/addresses by the kit).
        if (class_exists(AddressLink::class)) {
            AddressLink::register();
        }

        # Present only when geo-region is installed too (copied from links/geo-region by the kit).
        if (class_exists(RegionLink::class)) {
            RegionLink::register();
        }
    }
}
