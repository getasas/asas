<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Pins the public shape of the API ({status, message, data}) per endpoint group,
 * so internals (services, base classes) can be refactored without changing responses.
 */
class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    private string $clientToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        # Tokens are minted directly: a real login would leave the user cached in the guard.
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

    public function test_protected_routes_reject_guests(): void
    {
        $this->assertEnvelope($this->as()->getJson('/api/v1/client/profile'), 401, 'fail');
    }

    public function test_client_read_endpoints(): void
    {
        foreach (['profile'] as $path) {
            $this->assertEnvelope($this->as($this->clientToken)->getJson("/api/v1/client/{$path}"), 200);
        }
    }

    public function test_client_profile_update(): void
    {
        $this->assertEnvelope(
            $this->as($this->clientToken)->putJson('/api/v1/client/profile', ['full_name' => 'Renamed Client']),
            200
        );
        $this->assertSame('Renamed Client', $this->as($this->clientToken)->getJson('/api/v1/client/profile')->json('data.name'));
    }
}
