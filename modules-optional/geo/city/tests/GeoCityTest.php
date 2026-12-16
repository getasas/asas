<?php

declare(strict_types=1);

namespace Modules\GeoCity\Tests;

use App\Models\User;
use App\Support\Modules\ModelRelations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Modules\GeoCity\Models\City;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class GeoCityTest extends TestCase
{
    use RefreshDatabase;

    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    public function test_relations_are_added(): void
    {
        $this->assertTrue(ModelRelations::has(Country::class, 'cities'));
    }

    public function test_seeded_cities_are_listed_by_country(): void
    {
        $this->seed();

        $saudi = Country::where('short_name', 'SA')->firstOrFail();
        $this->assertSame(19, $saudi->cities()->count());

        $this->as()->getJson("/api/v1/client/cities?country_id={$saudi->id}&paginate=false")
            ->assertOk()
            ->assertJsonCount(19, 'data');
    }

    public function test_admin_crud_cycle_and_guests_are_rejected(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $saudi = Country::where('short_name', 'SA')->firstOrFail();

        $this->as()->getJson('/api/v1/admin/cities')->assertUnauthorized();
        $this->as($token)->postJson('/api/v1/admin/cities', [])->assertStatus(422);

        $this->as($token)->postJson('/api/v1/admin/cities', [
            'country_id' => $saudi->id, 'en' => ['name' => 'Yanbu'], 'ar' => ['name' => 'ينبع'],
        ])->assertSuccessful();
        $city = City::whereTranslation('name', 'Yanbu')->firstOrFail();

        $this->as($token)->getJson("/api/v1/admin/cities/{$city->id}")->assertOk()->assertJsonPath('data.country.id', $saudi->id);
        $this->as($token)->deleteJson("/api/v1/admin/cities/{$city->id}")->assertOk();
        $this->assertNull(City::find($city->id));
    }
}
