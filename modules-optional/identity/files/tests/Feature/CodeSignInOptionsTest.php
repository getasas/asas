<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\PinsBootEnv;
use Tests\TestCase;

/**
 * The sign-in by code routes exist only with signup=code or code-signin=on; with both at their defaults a project
 * has exactly the routes it had before, and sign-up still asks for a password. This app is booted with code-signin=on.
 */
class CodeSignInOptionsTest extends TestCase
{
    use PinsBootEnv, RefreshDatabase;

    /** @var array<string, string> */
    protected array $bootEnv = ['IDENTITY_CODE_SIGNIN' => 'on'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        Notification::fake();
        config(['verification.fixed_code' => '111111', 'rate-limit.login_per_minute' => 0, 'rate-limit.auth_per_minute' => 0]);
    }

    public function test_code_signin_on_adds_the_routes_and_keeps_the_old_way(): void
    {
        $user = new User;
        $user->forceFill(['full_name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'original-pass', 'user_type' => 'client', 'is_active' => true])->save();

        $token = $this->postJson('/api/v1/client/auth/login-code', ['login' => 'owner@example.test'])->assertOk()->json('data.verification_token');
        $this->postJson('/api/v1/client/auth/login-code/verify', ['login' => 'owner@example.test', 'code' => '111111', 'token' => $token])->assertOk();

        # Today's way: forgot-password, then verify.
        $old = $this->postJson('/api/v1/client/auth/forgot-password', ['login' => 'owner@example.test'])->json('data.verification_token');
        $this->postJson('/api/v1/client/auth/verify', ['login' => 'owner@example.test', 'code' => '111111', 'token' => $old])->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_sign_up_still_asks_for_a_password(): void
    {
        $response = $this->postJson('/api/v1/client/auth/register', ['full_name' => 'New', 'email' => 'new@example.test'])->assertStatus(422);

        $this->assertStringContainsStringIgnoringCase('password', $response->getContent());
    }
}
