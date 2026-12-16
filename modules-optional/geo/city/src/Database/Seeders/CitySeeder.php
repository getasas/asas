<?php

declare(strict_types=1);

namespace Modules\GeoCity\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Geo\Models\Country;
use Modules\GeoCity\Models\City;

/**
 * Saudi cities (the regional capitals and the main cities). Called by the geo GeoSeeder after the countries.
 * "region" is used only by the geo-region link (CityRegionSeeder).
 */
class CitySeeder extends Seeder
{
    /** @var array<string, array<int, array{slug: string, en: string, ar: string, region: string, lat: float, lng: float}>> The regional capitals plus the main cities. */
    public const CITIES = [
        'SA' => [
            ['slug' => 'riyadh', 'en' => 'Riyadh', 'ar' => 'الرياض', 'region' => 'riyadh-region', 'lat' => 24.7136, 'lng' => 46.6753],
            ['slug' => 'makkah', 'en' => 'Makkah', 'ar' => 'مكة المكرمة', 'region' => 'makkah-region', 'lat' => 21.3891, 'lng' => 39.8579],
            ['slug' => 'jeddah', 'en' => 'Jeddah', 'ar' => 'جدة', 'region' => 'makkah-region', 'lat' => 21.5433, 'lng' => 39.1728],
            ['slug' => 'taif', 'en' => 'Taif', 'ar' => 'الطائف', 'region' => 'makkah-region', 'lat' => 21.2703, 'lng' => 40.4158],
            ['slug' => 'madinah', 'en' => 'Madinah', 'ar' => 'المدينة المنورة', 'region' => 'madinah-region', 'lat' => 24.4672, 'lng' => 39.6024],
            ['slug' => 'buraydah', 'en' => 'Buraydah', 'ar' => 'بريدة', 'region' => 'qassim-region', 'lat' => 26.326, 'lng' => 43.975],
            ['slug' => 'dammam', 'en' => 'Dammam', 'ar' => 'الدمام', 'region' => 'eastern-province', 'lat' => 26.4207, 'lng' => 50.0888],
            ['slug' => 'khobar', 'en' => 'Al Khobar', 'ar' => 'الخبر', 'region' => 'eastern-province', 'lat' => 26.2172, 'lng' => 50.1971],
            ['slug' => 'hofuf', 'en' => 'Al Hofuf', 'ar' => 'الهفوف', 'region' => 'eastern-province', 'lat' => 25.3647, 'lng' => 49.5877],
            ['slug' => 'jubail', 'en' => 'Jubail', 'ar' => 'الجبيل', 'region' => 'eastern-province', 'lat' => 27.0046, 'lng' => 49.646],
            ['slug' => 'abha', 'en' => 'Abha', 'ar' => 'أبها', 'region' => 'asir-region', 'lat' => 18.2164, 'lng' => 42.5053],
            ['slug' => 'khamis-mushait', 'en' => 'Khamis Mushait', 'ar' => 'خميس مشيط', 'region' => 'asir-region', 'lat' => 18.3, 'lng' => 42.7333],
            ['slug' => 'tabuk', 'en' => 'Tabuk', 'ar' => 'تبوك', 'region' => 'tabuk-region', 'lat' => 28.3838, 'lng' => 36.555],
            ['slug' => 'hail', 'en' => 'Hail', 'ar' => 'حائل', 'region' => 'hail-region', 'lat' => 27.5114, 'lng' => 41.7208],
            ['slug' => 'arar', 'en' => 'Arar', 'ar' => 'عرعر', 'region' => 'northern-borders-region', 'lat' => 30.9753, 'lng' => 41.0381],
            ['slug' => 'jazan', 'en' => 'Jazan', 'ar' => 'جازان', 'region' => 'jazan-region', 'lat' => 16.8892, 'lng' => 42.5611],
            ['slug' => 'najran', 'en' => 'Najran', 'ar' => 'نجران', 'region' => 'najran-region', 'lat' => 17.4933, 'lng' => 44.1277],
            ['slug' => 'al-bahah', 'en' => 'Al Bahah', 'ar' => 'الباحة', 'region' => 'al-bahah-region', 'lat' => 20.0129, 'lng' => 41.4677],
            ['slug' => 'sakaka', 'en' => 'Sakaka', 'ar' => 'سكاكا', 'region' => 'al-jawf-region', 'lat' => 29.9697, 'lng' => 40.2064],
        ],
    ];

    public function run(): void
    {
        foreach (self::CITIES as $code => $cities) {
            $country = Country::where('short_name', $code)->first();
            if (! $country) {
                continue;
            }

            foreach ($cities as $i => $row) {
                # Safe to run twice: a city is found by its slug inside the country.
                $city = City::whereTranslation('slug', $row['slug'])->where('country_id', $country->id)->first() ?? new City;
                $city->fill([
                    'country_id' => $country->id,
                    'lat'        => $row['lat'],
                    'lng'        => $row['lng'],
                    'is_active'  => true,
                    'sort_order' => $i + 1,
                ]);
                $city->translateOrNew('en')->fill(['name' => $row['en'], 'slug' => $row['slug']]);
                $city->translateOrNew('ar')->fill(['name' => $row['ar'], 'slug' => $row['slug']]);
                $city->save();
            }
        }
    }
}
