<?php

declare(strict_types=1);

namespace Modules\Geo\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\GeoCity\Database\Seeders\CityRegionSeeder;
use Modules\GeoCity\Database\Seeders\CitySeeder;
use Modules\GeoDistrict\Database\Seeders\DistrictSeeder;
use Modules\GeoRegion\Database\Seeders\RegionSeeder;

/**
 * Sample places for every installed geo level, parents first. The levels are separate modules,
 * so only the seeders that exist run. Saudi Arabia only: its 13 regions, the main cities and a few Riyadh and Jeddah districts. The client fills the rest.
 */
class GeoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(array_values(array_filter([
            CountrySeeder::class,
            RegionSeeder::class,
            CitySeeder::class,
            CityRegionSeeder::class,   // the geo-city + geo-region link
            DistrictSeeder::class,
        ], 'class_exists')));
    }
}
