<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Tests;

use App\Contracts\FeatureFlags\FeatureFlagServiceInterface;
use App\Http\Resources\BaseResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\FeatureFlags\Database\Seeders\FeatureFlagSeeder;
use Modules\FeatureFlags\Http\Resources\FeatureFlagDetailsResource;
use Modules\FeatureFlags\Http\Resources\FeatureFlagResource;
use Modules\FeatureFlags\Models\FeatureFlag;
use Modules\FeatureFlags\Services\FeatureFlagService;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class FeatureFlagsTest extends TestCase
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
        $this->assertTrue(is_subclass_of(FeatureFlagResource::class, BaseResource::class));
        $this->assertTrue(is_subclass_of(FeatureFlagDetailsResource::class, BaseResource::class));
    }

    public function test_module_binds_the_database_service_and_helper_reads_it(): void
    {
        $this->assertInstanceOf(FeatureFlagService::class, app(FeatureFlagServiceInterface::class));

        FeatureFlag::create(['key' => 'on_flag', 'is_enabled' => true]);
        FeatureFlag::create(['key' => 'off_flag', 'is_enabled' => false]);
        app(FeatureFlagServiceInterface::class)->invalidate();

        $this->assertTrue(feature('on_flag'));
        $this->assertFalse(feature('off_flag'));
        $this->assertFalse(feature('missing'));
    }

    public function test_seeder_runs_twice_and_keeps_the_admin_value(): void
    {
        $this->seed(FeatureFlagSeeder::class);
        FeatureFlag::where('key', 'enable_notifications')->update(['is_enabled' => false]);

        $this->seed(FeatureFlagSeeder::class);

        $this->assertSame(1, FeatureFlag::where('key', 'enable_notifications')->count());
        $this->assertFalse((bool) FeatureFlag::where('key', 'enable_notifications')->value('is_enabled'));
    }

    public function test_bootstrap_delivers_the_flags(): void
    {
        $this->seed();

        $features = $this->as()->getJson('/api/v1/config/bootstrap')->assertOk()->json('data.features');

        $this->assertArrayHasKey('enable_notifications', $features);
    }

    public function test_admin_crud_toggle_and_guests_are_rejected(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());

        $this->as()->getJson('/api/v1/admin/feature-flags')->assertUnauthorized();
        $this->as($token)->getJson('/api/v1/admin/feature-flags')->assertOk()->assertJsonStructure(['status', 'message', 'data']);
        $this->as($token)->postJson('/api/v1/admin/feature-flags', [])->assertStatus(422);

        $this->as($token)->postJson('/api/v1/admin/feature-flags', ['key' => 'new_flag', 'is_enabled' => false])->assertSuccessful();
        $flag = FeatureFlag::where('key', 'new_flag')->firstOrFail();

        $this->as($token)->postJson("/api/v1/admin/feature-flags/{$flag->id}/toggle")->assertOk();
        $this->assertTrue($flag->fresh()->is_enabled);
        $this->assertTrue(feature('new_flag'));

        $this->as($token)->putJson("/api/v1/admin/feature-flags/{$flag->id}", ['description' => 'x'])->assertSuccessful();
        $this->as($token)->deleteJson("/api/v1/admin/feature-flags/{$flag->id}")->assertOk();
        $this->assertNull(FeatureFlag::find($flag->id));
    }
}
