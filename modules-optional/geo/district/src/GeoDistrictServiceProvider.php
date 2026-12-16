<?php

declare(strict_types=1);

namespace Modules\GeoDistrict;

use App\Support\Modules\ModelRelations;
use App\Support\Modules\ModuleServiceProvider;
use Modules\GeoCity\Models\City;
use Modules\GeoDistrict\Links\AddressLink;
use Modules\GeoDistrict\Models\District;

class GeoDistrictServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'geo-district';
    }

    public function boot(): void
    {
        parent::boot();

        ModelRelations::add(City::class, 'districts', fn (City $city) => $city->hasMany(District::class));
        # Present only when addresses is installed too (copied from links/addresses by the kit).
        if (class_exists(AddressLink::class)) {
            AddressLink::register();
        }
    }
}
