<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** With the default (identity.admin-login=password) nothing changed: the password route, no code routes, a password is required. */
class AdminCodeSignInDefaultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();
    }

    public function test_the_password_route_works_and_the_code_routes_do_not_exist(): void
    {
        $this->postJson('/api/v1/admin/auth/login', ['login' => 'admin@info.com', 'password' => '12345678'])->assertOk();
        $this->postJson('/api/v1/admin/auth/login-code', ['login' => 'admin@info.com'])->assertNotFound();
        $this->postJson('/api/v1/admin/auth/login-code/verify', ['login' => 'admin@info.com', 'code' => '111111', 'token' => 'x'])->assertNotFound();
    }

    public function test_a_supervisor_still_needs_a_password(): void
    {
        $token = JWTAuth::fromUser(User::query()->where('email', 'admin@info.com')->firstOrFail());
        $role  = \App\Models\Role::query()->firstOrFail();

        $this->withToken($token)->postJson('/api/v1/admin/supervisors', [
            'full_name' => 'No Password', 'email' => 'nopass@example.test', 'role_id' => $role->id,
        ])->assertStatus(422);
    }
}
