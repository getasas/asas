<?php

declare(strict_types=1);

namespace Modules\GeoRegion;

use App\Support\Modules\ModelRelations;
use App\Support\Modules\ModuleServiceProvider;
use Modules\Geo\Models\Country;
use Modules\GeoRegion\Links\AddressLink;
use Modules\GeoRegion\Models\Region;

class GeoRegionServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'geo-region';
    }

    public function boot(): void
    {
        parent::boot();

        ModelRelations::add(Country::class, 'regions', fn (Country $country) => $country->hasMany(Region::class));
        # Present only when addresses is installed too (copied from links/addresses by the kit).
        if (class_exists(AddressLink::class)) {
            AddressLink::register();
        }
    }
}
