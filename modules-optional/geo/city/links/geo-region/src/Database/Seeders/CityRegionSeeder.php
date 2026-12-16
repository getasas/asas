<?php

declare(strict_types=1);

namespace Modules\GeoCity\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\GeoCity\Models\City;
use Modules\GeoRegion\Models\Region;

/**
 * geo-city + geo-region link: puts the sample cities in their sample regions (CitySeeder::CITIES).
 */
class CityRegionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (CitySeeder::CITIES as $cities) {
            foreach ($cities as $row) {
                $region = Region::whereTranslation('slug', $row['region'])->first();
                $city   = City::whereTranslation('slug', $row['slug'])->first();

                if ($region && $city && $city->country_id === $region->country_id) {
                    $city->update(['region_id' => $region->id]);
                }
            }
        }
    }
}
