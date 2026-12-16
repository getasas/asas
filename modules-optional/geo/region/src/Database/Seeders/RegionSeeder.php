<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Geo\Models\Country;
use Modules\GeoRegion\Models\Region;

/**
 * The Saudi regions. Called by the geo GeoSeeder after the countries.
 */
class RegionSeeder extends Seeder
{
    /** @var array<string, array<int, array{en: string, ar: string, slug: string}>> The 13 administrative regions of Saudi Arabia. */
    public const REGIONS = [
        'SA' => [
            ['slug' => 'riyadh-region', 'en' => 'Riyadh Region', 'ar' => 'منطقة الرياض'],
            ['slug' => 'makkah-region', 'en' => 'Makkah Region', 'ar' => 'منطقة مكة المكرمة'],
            ['slug' => 'madinah-region', 'en' => 'Madinah Region', 'ar' => 'منطقة المدينة المنورة'],
            ['slug' => 'qassim-region', 'en' => 'Qassim Region', 'ar' => 'منطقة القصيم'],
            ['slug' => 'eastern-province', 'en' => 'Eastern Province', 'ar' => 'المنطقة الشرقية'],
            ['slug' => 'asir-region', 'en' => 'Asir Region', 'ar' => 'منطقة عسير'],
            ['slug' => 'tabuk-region', 'en' => 'Tabuk Region', 'ar' => 'منطقة تبوك'],
            ['slug' => 'hail-region', 'en' => 'Hail Region', 'ar' => 'منطقة حائل'],
            ['slug' => 'northern-borders-region', 'en' => 'Northern Borders Region', 'ar' => 'منطقة الحدود الشمالية'],
            ['slug' => 'jazan-region', 'en' => 'Jazan Region', 'ar' => 'منطقة جازان'],
            ['slug' => 'najran-region', 'en' => 'Najran Region', 'ar' => 'منطقة نجران'],
            ['slug' => 'al-bahah-region', 'en' => 'Al Bahah Region', 'ar' => 'منطقة الباحة'],
            ['slug' => 'al-jawf-region', 'en' => 'Al Jawf Region', 'ar' => 'منطقة الجوف'],
        ],
    ];

    public function run(): void
    {
        foreach (self::REGIONS as $code => $regions) {
            $country = Country::where('short_name', $code)->first();
            if (! $country) {
                continue;
            }

            foreach ($regions as $i => $row) {
                # Safe to run twice: a region is found by its slug inside the country.
                $region = Region::whereTranslation('slug', $row['slug'])->where('country_id', $country->id)->first() ?? new Region;
                $region->fill(['country_id' => $country->id, 'is_active' => true, 'sort_order' => $i + 1]);
                $region->translateOrNew('en')->fill(['name' => $row['en'], 'slug' => $row['slug']]);
                $region->translateOrNew('ar')->fill(['name' => $row['ar'], 'slug' => $row['slug']]);
                $region->save();
            }
        }
    }
}
