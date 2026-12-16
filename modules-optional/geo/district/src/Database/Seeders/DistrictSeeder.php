<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\GeoCity\Models\City;
use Modules\GeoDistrict\Models\District;

/**
 * Sample districts of Riyadh and Jeddah, by city slug. Called by the geo GeoSeeder after the cities.
 */
class DistrictSeeder extends Seeder
{
    /** @var array<string, array<int, array{slug: string, en: string, ar: string}>> A small sample for Riyadh and Jeddah; the client fills the rest. */
    public const DISTRICTS = [
        'riyadh' => [
            ['slug' => 'al-olaya', 'en' => 'Al Olaya', 'ar' => 'العليا'],
            ['slug' => 'al-malqa', 'en' => 'Al Malqa', 'ar' => 'الملقا'],
            ['slug' => 'al-nakheel', 'en' => 'Al Nakheel', 'ar' => 'النخيل'],
            ['slug' => 'hittin', 'en' => 'Hittin', 'ar' => 'حطين'],
            ['slug' => 'al-sulimaniyah', 'en' => 'Al Sulimaniyah', 'ar' => 'السليمانية'],
        ],
        'jeddah' => [
            ['slug' => 'al-rawdah', 'en' => 'Al Rawdah', 'ar' => 'الروضة'],
            ['slug' => 'al-shati', 'en' => 'Al Shati', 'ar' => 'الشاطئ'],
            ['slug' => 'al-hamra', 'en' => 'Al Hamra', 'ar' => 'الحمراء'],
            ['slug' => 'al-salamah', 'en' => 'Al Salamah', 'ar' => 'السلامة'],
        ],
    ];

    public function run(): void
    {
        foreach (self::DISTRICTS as $citySlug => $districts) {
            $city = City::whereTranslation('slug', $citySlug)->first();
            if (! $city) {
                continue;
            }

            foreach ($districts as $i => $row) {
                # Safe to run twice: a district is found by its slug inside the city.
                $district = District::whereTranslation('slug', $row['slug'])->where('city_id', $city->id)->first() ?? new District;
                $district->fill(['city_id' => $city->id, 'is_active' => true, 'sort_order' => $i + 1]);
                $district->translateOrNew('en')->fill(['name' => $row['en'], 'slug' => $row['slug']]);
                $district->translateOrNew('ar')->fill(['name' => $row['ar'], 'slug' => $row['slug']]);
                $district->save();
            }
        }
    }
}
