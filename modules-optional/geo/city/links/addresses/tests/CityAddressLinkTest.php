<?php

declare(strict_types=1);

namespace Modules\GeoCity\Tests;

use App\Models\Address;
use App\Models\User;
use App\Support\Modules\ModelRelations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\GeoCity\Models\City;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Present only when geo-city and addresses are both installed.
 */
final class CityAddressLinkTest extends TestCase
{
    use RefreshDatabase;

    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    public function test_addresses_get_a_city(): void
    {
        $this->assertTrue(Schema::hasColumn('addresses', 'city_id'));
        $this->assertTrue(ModelRelations::has(Address::class, 'city'));
        $this->assertInstanceOf(City::class, (new Address)->city()->getRelated());
        $this->assertContains('city', Address::geoRelations());
    }

    public function test_an_address_can_point_at_a_city(): void
    {
        $this->requiresIdentity();
        $this->seed();
        $token  = JWTAuth::fromUser(User::where('email', 'client@info.com')->firstOrFail());
        $riyadh = City::whereTranslation('slug', 'riyadh')->firstOrFail();

        $this->as($token)->postJson('/api/v1/client/addresses', [
            'name' => 'Home', 'address' => 'King Fahd Road', 'country_id' => $riyadh->country_id, 'city_id' => $riyadh->id,
        ])->assertSuccessful();
        $this->assertDatabaseHas('addresses', ['name' => 'Home', 'city_id' => $riyadh->id]);

        $this->as($token)->postJson('/api/v1/client/addresses', ['name' => 'Work', 'address' => 'x', 'country_id' => $riyadh->country_id, 'city_id' => 99999])
            ->assertStatus(422);
    }
}
