<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Support\Auth\PermissionSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->seed();
    }

    private function token(string $email): string
    {
        return JWTAuth::fromUser(User::where('email', $email)->firstOrFail());
    }

    private function fetch(string $token, string $path)
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $this->withToken($token)->getJson($path);
    }

    public function test_every_protected_route_has_a_seeded_permission(): void
    {
        $names = PermissionSync::routeNames();
        $this->assertNotEmpty($names);

        $seeded = Permission::query()->pluck('route_name')->all();
        $this->assertEqualsCanonicalizing($names, $seeded);
    }

    public function test_every_protected_route_is_named_so_it_can_be_checked(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (in_array('rbac.auto', $route->gatherMiddleware(), true)) {
                $this->assertNotEmpty($route->getName(), "Unnamed route under rbac.auto: {$route->uri()}");
            }
        }
    }

    public function test_super_admin_passes_and_client_is_refused_on_every_admin_get_route(): void
    {
        $admin  = $this->token('admin@info.com');
        $client = $this->token('client@info.com');

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (! $name || ! in_array('GET', $route->methods(), true) || ! in_array('rbac.auto', $route->gatherMiddleware(), true) || str_contains($route->uri(), '{') || PermissionSync::isExempt($name)) {
                continue;
            }

            $this->assertNotSame(403, $this->fetch($admin, '/'.$route->uri())->status(), "super admin refused on {$name}");
            $this->assertSame(403, $this->fetch($client, '/'.$route->uri())->status(), "client reached {$name}");
        }
    }

    public function test_supervisor_gets_only_what_is_granted(): void
    {
        $supervisor = User::where('email', 'supervisor@info.com')->firstOrFail();
        $token      = $this->token('supervisor@info.com');

        $this->assertSame(403, $this->fetch($token, '/api/v1/admin/users')->status());
        $this->assertSame(200, $this->fetch($token, '/api/v1/admin/profile')->status(), 'profile is exempt');

        $supervisor->role->permissions()->attach(Permission::where('route_name', 'admin.users.index')->value('id'));

        $this->assertSame(200, $this->fetch($token, '/api/v1/admin/users')->status());
        $this->assertSame(403, $this->fetch($token, '/api/v1/admin/roles')->status());
    }
}
