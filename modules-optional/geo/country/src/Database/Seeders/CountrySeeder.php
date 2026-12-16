<?php

declare(strict_types=1);

namespace Modules\Geo\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the default country (Saudi Arabia only for now) with bilingual translations.
 *
 * @package Modules\Geo
 */
class CountrySeeder extends Seeder
{
    /**
     * Seed the default country.
     *
     * @return void
     */
    public function run(): void
    {
        $countries = [
            [
                'phone_code'            => '966',
                'phone_starting_number' => '5',
                'phone_length'          => 9,
                'short_name'            => 'SA',
                'continent'             => 'asia',
                'translations'          => [
                    ['name' => 'Saudi Arabia', 'slug' => 'saudi-arabia', 'currency' => 'SAR', 'locale' => 'en', 'nationality' => 'Saudi'],
                    ['name' => 'المملكة العربية السعودية', 'slug' => 'al-mamlakah-al-arabiyah-as-saudiyah', 'currency' => 'SAR', 'locale' => 'ar', 'nationality' => 'سعودي'],
                ],
            ],
        ];

        foreach ($countries as $country) {
            # Safe to run twice: a country is found by its short name, a translation by country + locale.
            $fields = [
                'phone_code'            => $country['phone_code'],
                'phone_starting_number' => $country['phone_starting_number'],
                'phone_length'          => $country['phone_length'],
                'continent'             => $country['continent'],
                'updated_at'            => now(),
            ];

            $countryId = DB::table('countries')->where('short_name', $country['short_name'])->value('id');

            if ($countryId) {
                DB::table('countries')->where('id', $countryId)->update($fields);
            } else {
                $countryId = DB::table('countries')->insertGetId(
                    $fields + ['short_name' => $country['short_name'], 'created_at' => now()]
                );
            }

            foreach ($country['translations'] as $translation) {
                DB::table('country_translations')->updateOrInsert(
                    ['country_id' => $countryId, 'locale' => $translation['locale']],
                    [
                        'name'        => $translation['name'],
                        'slug'        => $translation['slug'],
                        'currency'    => $translation['currency'],
                        'nationality' => $translation['nationality'],
                    ],
                );
            }
        }
    }
}
