<?php

declare(strict_types=1);

namespace Modules\Geo\Tests;

use App\Models\Address;
use App\Models\User;
use App\Support\Modules\ModelRelations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Geo\Models\Country;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Present only when geo and addresses are both installed.
 */
final class CountryAddressLinkTest extends TestCase
{
    use RefreshDatabase;

    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    public function test_addresses_get_a_country(): void
    {
        $this->assertTrue(Schema::hasColumn('addresses', 'country_id'));
        $this->assertTrue(ModelRelations::has(Address::class, 'country'));
        $this->assertInstanceOf(Country::class, (new Address)->country()->getRelated());
        $this->assertContains('country', Address::geoRelations());
    }

    public function test_an_address_with_an_unknown_country_is_refused(): void
    {
        $this->requiresIdentity();
        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'client@info.com')->firstOrFail());

        $this->as($token)->postJson('/api/v1/client/addresses', ['name' => 'Home', 'address' => 'x', 'country_id' => 99999])
            ->assertStatus(422)
            ->assertJsonPath('message', 'The selected Country is invalid.');
    }
}
