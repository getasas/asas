<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Pins the public shape of the notification endpoints ({status, message, data}):
 * the shared inbox, the client inbox and the admin list.
 */
class NotificationsContractTest extends TestCase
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

    public function test_guests_are_refused(): void
    {
        $this->assertEnvelope($this->as()->getJson('/api/v1/notifications'), 401, 'fail');
    }

    public function test_admin_list(): void
    {
        $this->requiresAdmin();

        $this->assertEnvelope($this->as($this->adminToken)->getJson('/api/v1/admin/notifications'), 200);
    }

    public function test_client_list(): void
    {
        $this->assertEnvelope($this->as($this->clientToken)->getJson('/api/v1/client/notifications'), 200);
    }

    public function test_shared_list(): void
    {
        $this->assertEnvelope($this->as($this->clientToken)->getJson('/api/v1/notifications'), 200);
    }

    public function test_notification_endpoints(): void
    {
        $this->assertEnvelope($this->as($this->clientToken)->postJson('/api/v1/notifications/mark-all-read'), 200);
        $this->assertEnvelope($this->as($this->clientToken)->getJson('/api/v1/notifications/00000000-0000-0000-0000-000000000000'), 404, 'fail');
        # Today clearing an empty inbox answers 404 "not found"; pinned as is.
        $this->assertEnvelope($this->as($this->clientToken)->deleteJson('/api/v1/notifications/clear-all'), 404, 'fail');
    }
}
