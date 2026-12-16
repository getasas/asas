<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Verification\Models\Verification;
use Tests\TestCase;

class PhoneSignInTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = '1111';

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        Notification::fake();
        config(['verification.fixed_code' => self::CODE]);
    }

    private function mode(string $mode): void
    {
        config(['identity.login_field' => $mode]);
    }

    private function user(array $extra = []): User
    {
        $user = new User;
        $user->forceFill([
            'full_name' => 'Someone',
            'email'     => 'someone@example.test',
            'phone'     => '966500000001',
            'password'  => 'original-pass',
            'user_type' => 'client',
            'is_active' => true,
            ...$extra,
        ])->save();

        return $user;
    }

    private function register(array $data)
    {
        return $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'New Person', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass', ...$data,
        ]);
    }

    private function verify(string $login, string $token)
    {
        return $this->postJson('/api/v1/client/auth/verify', ['login' => $login, 'code' => self::CODE, 'token' => $token]);
    }

    private function forgot(string $login): string
    {
        return $this->postJson('/api/v1/client/auth/forgot-password', ['login' => $login])
            ->assertOk()->json('data.verification_token');
    }

    public function test_phone_mode_register_sends_a_code_to_the_phone(): void
    {
        $this->mode('phone');

        $token = $this->register(['phone' => '966500000009', 'phone_code' => '966'])
            ->assertStatus(201)->json('data.verification_token');

        $this->assertNotEmpty($token);
        $this->assertDatabaseHas('verifications', ['token' => $token, 'type' => 'phone', 'target' => '966500000009', 'phone_code' => '966']);
    }

    public function test_email_mode_refuses_a_phone_only_registration(): void
    {
        $this->mode('email');

        $this->register(['phone' => '966500000009', 'phone_code' => '966'])->assertStatus(422);
        $this->assertSame(0, Verification::query()->count());
    }

    public function test_both_mode_accepts_an_email_alone_and_a_phone_alone(): void
    {
        $this->mode('both');

        $this->register(['email' => 'a@example.test'])->assertStatus(201);
        $this->register(['phone' => '966500000010', 'phone_code' => '966'])->assertStatus(201);
        $this->register([])->assertStatus(422);

        $this->assertDatabaseHas('verifications', ['type' => 'email', 'target' => 'a@example.test']);
        $this->assertDatabaseHas('verifications', ['type' => 'phone', 'target' => '966500000010']);
    }

    public function test_a_phone_that_already_belongs_to_an_account_is_refused(): void
    {
        $this->mode('phone');
        $this->user();

        $this->register(['phone' => '966500000001', 'phone_code' => '966'])->assertStatus(422);
    }

    public function test_a_phone_typed_with_signs_collides_with_the_stored_digits(): void
    {
        $this->mode('both');
        $this->user();

        $this->register(['phone' => '+966 (500) 000-001', 'phone_code' => '966'])->assertStatus(422);
    }

    public function test_verify_by_phone_creates_a_client_with_the_phone_verified(): void
    {
        $this->mode('phone');

        $token    = $this->register(['phone' => '+966 500 000 777', 'phone_code' => '966'])->json('data.verification_token');
        $response = $this->verify('966500000777', $token)->assertOk();

        $this->assertNotEmpty($response->json('data.token'));

        $user = User::query()->where('phone', '966500000777')->firstOrFail();
        $this->assertSame('client', $user->user_type->value ?? $user->user_type);
        $this->assertSame('966', $user->phone_code);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNull($user->email_verified_at);
    }

    public function test_login_by_phone_works_under_phone_and_both_and_is_refused_under_email(): void
    {
        $this->user();

        foreach (['phone', 'both'] as $mode) {
            $this->mode($mode);
            $this->postJson('/api/v1/client/auth/login', ['login' => '+966 500-000-001', 'password' => 'original-pass'])
                ->assertOk();
        }

        $this->mode('email');
        $response = $this->postJson('/api/v1/client/auth/login', ['login' => '966500000001', 'password' => 'original-pass'])
            ->assertStatus(422);
        $this->assertSame(__('Invalid email or password, please try again!'), $response->json('message'));
    }

    public function test_login_by_email_is_refused_under_phone_mode(): void
    {
        $this->user();
        $this->mode('phone');

        $this->postJson('/api/v1/client/auth/login', ['login' => 'someone@example.test', 'password' => 'original-pass'])
            ->assertStatus(422);
    }

    public function test_a_code_confirmed_for_one_phone_never_signs_in_another(): void
    {
        $this->mode('phone');
        $this->user(['email' => 'victim@example.test', 'phone' => '966500000001']);
        $this->user(['email' => 'attacker@example.test', 'phone' => '966500000002']);

        $token    = $this->forgot('966500000002');
        $response = $this->verify('966500000001', $token)->assertStatus(422);

        $this->assertNull($response->json('data.token'));
        $this->assertNull(User::query()->where('phone', '966500000001')->first()->phone_verified_at);
    }

    public function test_a_banned_account_cannot_sign_in_by_phone_with_a_code(): void
    {
        $this->mode('phone');
        $this->user(['is_ban' => true]);

        $response = $this->verify('966500000001', $this->forgot('966500000001'))->assertStatus(422);

        $this->assertNull($response->json('data.token'));
    }
}
