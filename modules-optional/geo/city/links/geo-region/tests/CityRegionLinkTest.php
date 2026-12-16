<?php

declare(strict_types=1);

namespace Modules\GeoCity\Tests;

use App\Models\User;
use App\Support\Modules\ModelRelations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Geo\Models\Country;
use Modules\GeoCity\Models\City;
use Modules\GeoRegion\Models\Region;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Present only when geo-city and geo-region are both installed.
 */
final class CityRegionLinkTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $this->withToken(JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail()));
    }

    public function test_cities_belong_to_regions(): void
    {
        $this->seed();

        $this->assertTrue(Schema::hasColumn('cities', 'region_id'));
        $this->assertTrue(ModelRelations::has(City::class, 'region'));

        $makkahRegion = Region::whereTranslation('slug', 'makkah-region')->firstOrFail();
        $this->assertSame(['jeddah', 'makkah', 'taif'], $makkahRegion->load('cities.translations')->cities->map(fn (City $c) => $c->translate('en')->slug)->sort()->values()->all());

        $this->getJson("/api/v1/client/cities?region_id={$makkahRegion->id}&paginate=false")->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_a_city_cannot_get_a_region_of_another_country(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $saudi = Country::where('short_name', 'SA')->firstOrFail();
        # A region of another country (the kit seeds Saudi Arabia only).
        $other = Country::create(['short_name' => 'XX', 'phone_code' => '999', 'continent' => 'asia']);
        $other->translateOrNew('en')->fill(['name' => 'Other Country', 'slug' => 'other-country']);
        $other->save();
        $foreign = Region::create(['country_id' => $other->id, 'is_active' => true]);
        $foreign->translateOrNew('en')->fill(['name' => 'Other Region', 'slug' => 'other-region']);
        $foreign->save();

        $this->admin()->postJson('/api/v1/admin/cities', [
            'country_id' => $saudi->id, 'region_id' => $foreign->id, 'en' => ['name' => 'Yanbu'], 'ar' => ['name' => 'ينبع'],
        ])->assertStatus(422);
    }
}
