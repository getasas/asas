<?php

declare(strict_types=1);

namespace Modules\Devices\Tests;

use App\Models\User;
use App\Support\Modules\UserRelations;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Modules\Devices\Models\Device;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class DevicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
    }

    public function test_devices_relation_is_registered_on_user(): void
    {
        $this->assertTrue(UserRelations::has('devices'));
        $this->assertTrue((new User)->isRelation('devices'));
        $this->assertInstanceOf(Device::class, (new User)->devices()->getRelated());
    }

    public function test_register_device_route_works_with_auth_and_is_idempotent(): void
    {
        $this->seed();
        $user  = User::where('email', 'client@info.com')->firstOrFail();
        $token = JWTAuth::fromUser($user);

        $payload = ['device_id' => 'dev-1', 'device_token' => 'tok-1', 'device_type' => 'ios'];

        $this->withToken($token)->postJson('/api/v1/client/notifications/device', $payload)->assertOk();
        $this->withToken($token)->postJson('/api/v1/client/notifications/device', ['device_token' => 'tok-2'] + $payload)->assertOk();

        $this->assertSame(1, Device::count());
        $this->assertSame('tok-2', $user->devices()->first()->token);
    }

    public function test_prune_deletes_only_devices_not_seen_within_the_window(): void
    {
        $this->seed();
        $user = User::where('email', 'client@info.com')->firstOrFail();
        $old  = $user->devices()->create(['device_id' => 'old', 'token' => 't1', 'type' => 'ios']);
        $new  = $user->devices()->create(['device_id' => 'new', 'token' => 't2', 'type' => 'ios']);
        $old->forceFill(['updated_at' => now()->subDays(91)])->saveQuietly();
        $new->forceFill(['updated_at' => now()->subDays(89)])->saveQuietly();

        $this->artisan('devices:prune')->assertSuccessful();

        $this->assertDatabaseMissing('devices', ['device_id' => 'old']);
        $this->assertDatabaseHas('devices', ['device_id' => 'new']);
    }

    public function test_prune_command_is_scheduled(): void
    {
        Artisan::all();
        $scheduled = collect(app(Schedule::class)->events())
            ->contains(fn ($e) => str_contains($e->command, 'devices:prune'));

        $this->assertTrue($scheduled);
    }

    public function test_account_deletion_removes_the_users_devices(): void
    {
        $this->seed();
        $user  = User::where('email', 'client@info.com')->firstOrFail();
        $token = JWTAuth::fromUser($user);
        $user->devices()->create(['device_id' => 'd1', 'token' => 't1', 'type' => 'ios']);

        $this->withToken($token)->deleteJson('/api/v1/client/profile', ['password' => '12345678'])->assertOk();

        $this->assertSame(0, Device::count());
    }

    public function test_register_device_requires_auth(): void
    {
        $this->postJson('/api/v1/client/notifications/device', [])->assertUnauthorized();
    }

    public function test_route_keeps_its_name_and_middleware(): void
    {
        $route = app('router')->getRoutes()->getByName('client.notifications.device');

        $this->assertNotNull($route);
        $this->assertSame('api/v1/client/notifications/device', $route->uri());
        $this->assertContains('auth:api', $route->gatherMiddleware());
    }
}
