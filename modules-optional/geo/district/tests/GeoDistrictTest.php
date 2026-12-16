<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Tests;

use App\Models\User;
use App\Support\Modules\ModelRelations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GeoCity\Models\City;
use Modules\GeoDistrict\Models\District;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class GeoDistrictTest extends TestCase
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
        $this->assertTrue(ModelRelations::has(City::class, 'districts'));
    }

    public function test_seeded_districts_are_listed_by_city(): void
    {
        $this->seed();

        $riyadh = City::whereTranslation('slug', 'riyadh')->firstOrFail();
        $this->assertSame(5, $riyadh->districts()->count());

        $this->as()->getJson("/api/v1/client/districts?city_id={$riyadh->id}&paginate=false")
            ->assertOk()
            ->assertJsonCount(5, 'data');
    }

    public function test_admin_crud_cycle_and_guests_are_rejected(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token  = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $riyadh = City::whereTranslation('slug', 'riyadh')->firstOrFail();

        $this->as()->getJson('/api/v1/admin/districts')->assertUnauthorized();
        $this->as($token)->postJson('/api/v1/admin/districts', [])->assertStatus(422);

        $this->as($token)->postJson('/api/v1/admin/districts', [
            'city_id' => $riyadh->id, 'en' => ['name' => 'Al Yasmin'], 'ar' => ['name' => 'الياسمين'],
        ])->assertSuccessful();
        $district = District::whereTranslation('name', 'Al Yasmin')->firstOrFail();

        $this->as($token)->getJson("/api/v1/admin/districts/{$district->id}")->assertOk()->assertJsonPath('data.city.id', $riyadh->id);
        $this->as($token)->deleteJson("/api/v1/admin/districts/{$district->id}")->assertOk();
        $this->assertNull(District::find($district->id));
    }
}
