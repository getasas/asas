<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Tests;

use App\Models\User;
use App\Support\Modules\ModelRelations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Modules\GeoRegion\Models\Region;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class GeoRegionTest extends TestCase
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
        $this->assertTrue(ModelRelations::has(Country::class, 'regions'));
    }

    public function test_seeded_regions_belong_to_their_country_and_are_listed_by_country(): void
    {
        $this->seed();

        $saudi = Country::where('short_name', 'SA')->firstOrFail();
        $this->assertSame(13, $saudi->regions()->count());

        $this->as()->getJson("/api/v1/client/regions?country_id={$saudi->id}&paginate=false")
            ->assertOk()
            ->assertJsonCount(13, 'data');
    }

    public function test_admin_crud_cycle_and_guests_are_rejected(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $saudi = Country::where('short_name', 'SA')->firstOrFail();

        $this->as()->getJson('/api/v1/admin/regions')->assertUnauthorized();
        $this->as($token)->postJson('/api/v1/admin/regions', [])->assertStatus(422);

        $this->as($token)->postJson('/api/v1/admin/regions', [
            'country_id' => $saudi->id, 'en' => ['name' => 'Sample Region'], 'ar' => ['name' => 'منطقة تجريبية'],
        ])->assertSuccessful();
        $region = Region::whereTranslation('name', 'Sample Region')->firstOrFail();

        $this->as($token)->getJson("/api/v1/admin/regions/{$region->id}")->assertOk()->assertJsonPath('data.country.id', $saudi->id);
        $this->as($token)->deleteJson("/api/v1/admin/regions/{$region->id}")->assertOk();
        $this->assertNull(Region::find($region->id));
    }
}
