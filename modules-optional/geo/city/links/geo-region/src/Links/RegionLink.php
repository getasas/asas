<?php

declare(strict_types=1);

namespace Modules\GeoCity\Links;

use App\Support\Modules\ModelRelations;
use Modules\GeoCity\Models\City;
use Modules\GeoRegion\Models\Region;

/**
 * geo-city + geo-region link. Copied in only when both modules are installed;
 * GeoCityServiceProvider calls register() when this class exists.
 */
final class RegionLink
{
    public static function register(): void
    {
        ModelRelations::add(City::class, 'region', fn (City $city) => $city->belongsTo(Region::class, 'region_id'));
        ModelRelations::add(Region::class, 'cities', fn (Region $region) => $region->hasMany(City::class, 'region_id'));
    }
}
