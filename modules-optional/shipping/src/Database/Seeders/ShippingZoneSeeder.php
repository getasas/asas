<?php

declare(strict_types=1);

namespace Modules\Shipping\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Geo\Models\Country;
use Modules\GeoCity\Models\City;
use Modules\Shipping\Models\ShippingZone;

/**
 * Sample zones per country, each with the sample cities it delivers to (by city slug).
 * Runs after the geo seeders.
 */
class ShippingZoneSeeder extends Seeder
{
    public function run(): void
    {
        $zones = [
            'SA' => [
                ['cost' => 25.00, 'min' => 1, 'max' => 2, 'cities' => ['riyadh', 'buraydah'], 'en' => 'Central Zone', 'ar' => 'المنطقة الوسطى', 'slug' => 'central-zone'],
                ['cost' => 35.00, 'min' => 2, 'max' => 4, 'cities' => ['jeddah', 'makkah', 'taif', 'madinah'], 'en' => 'Western Zone', 'ar' => 'المنطقة الغربية', 'slug' => 'western-zone'],
                ['cost' => 35.00, 'min' => 2, 'max' => 4, 'cities' => ['dammam', 'khobar', 'hofuf', 'jubail'], 'en' => 'Eastern Zone', 'ar' => 'المنطقة الشرقية', 'slug' => 'eastern-zone'],
                ['cost' => 45.00, 'min' => 3, 'max' => 5, 'cities' => ['abha', 'khamis-mushait', 'jazan', 'najran', 'al-bahah'], 'en' => 'Southern Zone', 'ar' => 'المنطقة الجنوبية', 'slug' => 'southern-zone'],
                ['cost' => 45.00, 'min' => 3, 'max' => 5, 'cities' => ['tabuk', 'hail', 'arar', 'sakaka'], 'en' => 'Northern Zone', 'ar' => 'المنطقة الشمالية', 'slug' => 'northern-zone'],
            ],
        ];

        foreach ($zones as $code => $rows) {
            $country = Country::where('short_name', $code)->first();
            if (! $country) {
                continue;
            }

            foreach ($rows as $row) {
                # Safe to run twice: a zone is found by its slug inside the country.
                $zone = ShippingZone::whereTranslation('slug', $row['slug'])->where('country_id', $country->id)->first() ?? new ShippingZone;
                $zone->fill([
                    'country_id'            => $country->id,
                    'shipping_cost'         => $row['cost'],
                    'delivery_eta_min_days' => $row['min'],
                    'delivery_eta_max_days' => $row['max'],
                    'is_active'             => true,
                ]);
                $zone->translateOrNew('en')->fill(['name' => $row['en'], 'slug' => $row['slug']]);
                $zone->translateOrNew('ar')->fill(['name' => $row['ar'], 'slug' => $row['slug']]);
                $zone->save();

                City::where('country_id', $country->id)
                    ->whereHas('translations', fn ($q) => $q->whereIn('slug', $row['cities']))
                    ->update(['shipping_zone_id' => $zone->id]);
            }
        }
    }
}
