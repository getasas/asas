<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Modules\Verification\Models\Verification;
use Tests\TestCase;

class ClosedRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = '1111';

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        Notification::fake();
        config(['verification.fixed_code' => self::CODE, 'identity.login_field' => 'email']);
    }

    private function user(): User
    {
        $user = new User;
        $user->forceFill([
            'full_name' => 'Someone',
            'email'     => 'someone@example.test',
            'phone'     => '966500000001',
            'password'  => 'original-pass',
            'user_type' => 'client',
            'is_active' => true,
        ])->save();

        return $user;
    }

    private function register(string $email)
    {
        return $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'New Person', 'email' => $email, 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ]);
    }

    private function sendCode(string $login, string $route = 'forgot-password'): string
    {
        return $this->postJson('/api/v1/client/auth/'.$route, ['login' => $login])
            ->assertOk()->json('data.verification_token');
    }

    private function verify(string $login, string $token)
    {
        return $this->postJson('/api/v1/client/auth/verify', ['login' => $login, 'code' => self::CODE, 'token' => $token]);
    }

    public function test_closed_registration_refuses_register_and_sends_nothing(): void
    {
        config(['identity.registration' => 'closed']);

        $this->register('new@example.test')->assertStatus(403);

        $this->assertSame(0, Verification::query()->count());
        Notification::assertNothingSent();
    }

    public function test_closed_registration_never_creates_a_user_on_verify(): void
    {
        # A sign-up started while registration was open, finished after it closed.
        $token = $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'Stranger', 'email' => 'stranger@example.test',
            'password'  => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ])->assertCreated()->json('data.verification_token');
        config(['identity.registration' => 'closed']);

        $this->verify('stranger@example.test', $token)->assertStatus(403);

        $this->assertSame(0, User::query()->count());
    }

    public function test_closed_registration_still_lets_an_existing_client_verify(): void
    {
        $user  = $this->user();
        $token = $this->sendCode($user->email);
        config(['identity.registration' => 'closed', 'identity.code_signin' => 'on']);

        $response = $this->verify($user->email, $token)->assertOk();

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_closed_registration_still_lets_an_existing_client_reset_the_password(): void
    {
        $user  = $this->user();
        $token = $this->sendCode($user->email);
        config(['identity.registration' => 'closed']);

        $this->verify($user->email, $token)->assertOk();
        $this->postJson('/api/v1/client/auth/reset-password', [
            'token' => $token, 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertOk();

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
    }

    public function test_open_registration_accepts_register(): void
    {
        config(['identity.registration' => 'open']);

        $this->register('new@example.test')->assertStatus(201);
    }

    public function test_an_unknown_value_counts_as_closed(): void
    {
        config(['identity.registration' => 'weird']);

        $this->register('new@example.test')->assertStatus(403);
    }
}
