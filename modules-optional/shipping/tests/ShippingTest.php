<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests;

use App\Http\Resources\BaseResource;
use App\Models\User;
use App\Support\Modules\ModelRelations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Geo\Models\Country;
use Modules\GeoCity\Models\City;
use Modules\Shipping\Http\Resources\ShippingZoneDetailsResource;
use Modules\Shipping\Http\Resources\ShippingZoneResource;
use Modules\Shipping\Models\ShippingZone;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class ShippingTest extends TestCase
{
    use RefreshDatabase;

    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    public function test_resources_extend_the_admin_base_resource(): void
    {
        $this->assertTrue(is_subclass_of(ShippingZoneResource::class, BaseResource::class));
        $this->assertTrue(is_subclass_of(ShippingZoneDetailsResource::class, BaseResource::class));
    }

    public function test_zones_attach_to_cities(): void
    {
        $this->assertTrue(Schema::hasColumn('cities', 'shipping_zone_id'));
        $this->assertTrue(ModelRelations::has(Country::class, 'shippingZones'));
        $this->assertTrue(ModelRelations::has(City::class, 'shippingZone'));
        $this->assertInstanceOf(City::class, (new ShippingZone)->cities()->getRelated());
    }

    public function test_seeded_cities_point_at_a_zone(): void
    {
        $this->seed();

        $this->assertSame(5, ShippingZone::count());
        $riyadh = City::whereTranslation('slug', 'riyadh')->firstOrFail();
        $this->assertSame('central-zone', $riyadh->shippingZone->translate('en')->slug);
        $this->assertSame(5, Country::where('short_name', 'SA')->firstOrFail()->shippingZones()->count());
    }

    public function test_admin_listing_loads_the_country_and_guests_are_rejected(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());

        $this->as()->getJson('/api/v1/admin/shipping-zones')->assertUnauthorized();

        $response = $this->as($token)->getJson('/api/v1/admin/shipping-zones')->assertOk();
        $this->assertNotEmpty($response->json('data.shipping_zones.0.country.name'));
    }

    public function test_admin_crud_cycle_with_cities(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token  = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $saudi  = Country::where('short_name', 'SA')->firstOrFail();
        $jeddah = City::whereTranslation('slug', 'jeddah')->firstOrFail();
        # A city of another country (the kit seeds Saudi Arabia only).
        $other = Country::create(['short_name' => 'XX', 'phone_code' => '999', 'continent' => 'asia']);
        $other->translateOrNew('en')->fill(['name' => 'Other Country', 'slug' => 'other-country']);
        $other->save();
        $foreign = City::create(['country_id' => $other->id, 'lat' => 0, 'lng' => 0, 'is_active' => true]);
        $foreign->translateOrNew('en')->fill(['name' => 'Other City', 'slug' => 'other-city']);
        $foreign->save();

        $this->as($token)->postJson('/api/v1/admin/shipping-zones', [])->assertStatus(422);

        $zone = [
            'country_id' => $saudi->id, 'shipping_cost' => 10, 'delivery_eta_min_days' => 1, 'delivery_eta_max_days' => 2,
            'en'         => ['name' => 'Coast Zone'], 'ar' => ['name' => 'منطقة الساحل'],
        ];

        # A city of another country is refused.
        $this->as($token)->postJson('/api/v1/admin/shipping-zones', $zone + ['city_ids' => [$foreign->id]])->assertStatus(422);

        $this->as($token)->postJson('/api/v1/admin/shipping-zones', $zone + ['city_ids' => [$jeddah->id]])->assertSuccessful();
        $created = ShippingZone::whereTranslation('name', 'Coast Zone')->firstOrFail();
        $this->assertSame($created->id, $jeddah->fresh()->shipping_zone_id);

        $this->as($token)->getJson("/api/v1/admin/shipping-zones/{$created->id}")->assertOk();
        $this->as($token)->putJson("/api/v1/admin/shipping-zones/{$created->id}", ['shipping_cost' => 12, 'city_ids' => []])->assertSuccessful();
        $this->assertEquals(12, $created->fresh()->shipping_cost);
        $this->assertNull($jeddah->fresh()->shipping_zone_id);

        $this->as($token)->deleteJson("/api/v1/admin/shipping-zones/{$created->id}")->assertOk();
        $this->assertNull(ShippingZone::find($created->id));
    }
}
