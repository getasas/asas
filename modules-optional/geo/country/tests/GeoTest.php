<?php

declare(strict_types=1);

namespace Modules\Geo\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class GeoTest extends TestCase
{
    use RefreshDatabase;

    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    public function test_seeded_countries_are_listed_without_auth(): void
    {
        $this->seed();

        $this->assertSame(['SA'], Country::orderBy('short_name')->pluck('short_name')->all());
        $this->as()->getJson('/api/v1/client/countries?paginate=false')
            ->assertOk()
            ->assertJsonStructure(['status', 'message', 'data'])
            ->assertJsonCount(1, 'data');
    }

    public function test_admin_can_list_and_guests_are_rejected(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());

        $this->as($token)->getJson('/api/v1/admin/countries')->assertOk()->assertJsonStructure(['status', 'message', 'data']);
        $this->as()->getJson('/api/v1/admin/countries')->assertUnauthorized();
    }
}
