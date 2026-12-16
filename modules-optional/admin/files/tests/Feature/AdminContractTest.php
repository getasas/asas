<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Pins the public shape of the admin API ({status, message, data}), so internals
 * (services, base classes) can be refactored without changing responses.
 */
class AdminContractTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken;

    private string $clientToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->seed();

        # Tokens are minted directly: a real login would leave the user cached in the guard.
        $this->adminToken  = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $this->clientToken = JWTAuth::fromUser(User::where('email', 'client@info.com')->firstOrFail());
    }

    /** Fresh request: the JWT guard caches the logged-in user inside one test process. */
    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    private function assertEnvelope($response, int $status, string $state = 'success'): void
    {
        $response->assertStatus($status)->assertJsonStructure(['status', 'message', 'data']);
        $this->assertSame($state, $response->json('status'));
    }

    public function test_login_returns_token_and_envelope(): void
    {
        $login = $this->as()->postJson('/api/v1/admin/auth/login', ['login' => 'admin@info.com', 'password' => '12345678']);
        $this->assertEnvelope($login, 200);
        $this->assertNotEmpty($login->json('data.token'));

        $this->assertNotEmpty($this->adminToken);
        $this->assertNotEmpty($this->clientToken);

        $bad = $this->as()->postJson('/api/v1/admin/auth/login', ['login' => 'admin@info.com', 'password' => 'wrong-pass']);
        $this->assertContains($bad->status(), [401, 422]);
        $this->assertNotSame('success', $bad->json('status'));
    }

    public function test_changing_the_password_ends_the_old_token_and_returns_a_new_one(): void
    {
        $response = $this->as($this->adminToken)->postJson('/api/v1/admin/profile/change-password', [
            'current_password' => '12345678', 'password' => 'a-new-password-1', 'password_confirmation' => 'a-new-password-1',
        ]);
        $this->assertEnvelope($response, 200);
        $new = $response->json('data.token');
        $this->assertNotEmpty($new);

        $this->assertEnvelope($this->as($new)->getJson('/api/v1/admin/profile'), 200);
        $old = $this->as($this->adminToken)->getJson('/api/v1/admin/profile');
        $this->assertEnvelope($old, 401, 'fail');
        $this->assertSame('token_revoked', $old->json('data.error_code'));
    }

    public function test_admin_routes_reject_guests(): void
    {
        foreach (['admin/profile', 'admin/roles'] as $path) {
            $this->assertEnvelope($this->as()->getJson("/api/v1/{$path}"), 401, 'fail');
        }
    }

    public function test_admin_read_endpoints(): void
    {
        foreach (['profile', 'dashboard', 'roles', 'supervisors', 'users', 'permissions'] as $path) {
            $this->assertEnvelope($this->as($this->adminToken)->getJson("/api/v1/admin/{$path}"), 200);
        }
    }

    public function test_client_cannot_use_admin_routes(): void
    {
        foreach (['supervisors', 'users', 'roles'] as $path) {
            $status = $this->as($this->clientToken)->getJson("/api/v1/admin/{$path}")->status();
            $this->assertContains($status, [401, 403], "client reached admin/{$path} with status {$status}");
        }
    }
}
