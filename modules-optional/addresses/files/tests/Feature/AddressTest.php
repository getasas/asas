<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Pins the client address flow (create, list, update, default, delete) against the real table.
 * It exists because the request once validated fields the table did not have.
 */
class AddressTest extends TestCase
{
    use RefreshDatabase;

    private function as(): static
    {
        $this->seed();
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $this->withToken(JWTAuth::fromUser(User::where('email', 'client@info.com')->firstOrFail()));
    }

    /** With the geo module installed a country is required; without it the field is a plain column. */
    private function geo(): array
    {
        $country = class_exists(Country::class) ? Country::query()->value('id') : null;

        return $country ? ['country_id' => $country] : [];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
    }

    public function test_client_can_create_list_update_and_delete_an_address(): void
    {
        $client = $this->as();

        $created = $client->postJson('/api/v1/client/addresses', [
            'name'    => 'Home',
            'address' => 'King Fahd Road',
            'lat'     => 24.7136,
            'lng'     => 46.6753,
            'notes'   => 'Second floor',
        ] + $this->geo());
        $created->assertSuccessful();
        $this->assertDatabaseHas('addresses', ['name' => 'Home', 'address' => 'King Fahd Road', 'notes' => 'Second floor']);
        $id = Address::where('name', 'Home')->value('id');

        $client->getJson('/api/v1/client/addresses')->assertSuccessful();

        $client->putJson("/api/v1/client/addresses/{$id}", ['name' => 'Office'])->assertSuccessful();
        $this->assertDatabaseHas('addresses', ['id' => $id, 'name' => 'Office']);

        $client->postJson("/api/v1/client/addresses/{$id}/default")->assertSuccessful();
        $this->assertDatabaseHas('addresses', ['id' => $id, 'is_default' => true]);

        $client->deleteJson("/api/v1/client/addresses/{$id}")->assertSuccessful();
        $this->assertDatabaseMissing('addresses', ['id' => $id]);
    }

    public function test_missing_name_is_a_validation_error(): void
    {
        $this->as()->postJson('/api/v1/client/addresses', ['address' => 'x'])->assertStatus(422);
    }

    public function test_deleting_the_account_removes_its_addresses(): void
    {
        $client = $this->as();
        $userId = User::where('email', 'client@info.com')->value('id');
        Address::query()->create(['user_id' => $userId, 'name' => 'Home', 'address' => 'x']);

        $client->deleteJson('/api/v1/client/profile', ['password' => '12345678'])->assertOk();

        $this->assertSame(0, Address::query()->where('user_id', $userId)->count());
    }
}
