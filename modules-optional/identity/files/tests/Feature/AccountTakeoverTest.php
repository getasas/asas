<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountTakeoverTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = '1111';

    private int $phoneCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['verification.fixed_code' => self::CODE]);
    }

    /**
     * Every sign-in mode, and the field the test signs in with.
     *
     * @return array<string, array{string, string}>
     */
    public static function signInModes(): array
    {
        return [
            'email'        => ['email', 'email'],
            'phone'        => ['phone', 'phone'],
            'both by email' => ['both', 'email'],
            'both by phone' => ['both', 'phone'],
        ];
    }

    /**
     * Only the two single-field modes.
     *
     * @return array<string, array{string, string}>
     */
    public static function singleFieldModes(): array
    {
        return [
            'email' => ['email', 'email'],
            'phone' => ['phone', 'phone'],
        ];
    }

    /**
     * An account always has both an email and a unique phone (digits only).
     */
    private function user(string $name, string $type = 'client', array $extra = []): User
    {
        $user = new User;
        $user->forceFill([
            'full_name' => 'Someone',
            'email'     => $name . '@example.test',
            'phone'     => '96650' . str_pad((string) ++$this->phoneCounter, 7, '0', STR_PAD_LEFT),
            'password'  => 'original-pass',
            'user_type' => $type,
            'is_active' => true,
            ...$extra,
        ])->save();

        return $user;
    }

    /**
     * The login value of an account for the field the test signs in with.
     */
    private function login(User $user, string $by): string
    {
        return $by === 'phone' ? $user->phone : $user->email;
    }

    /**
     * A login value for a target that has no account: same field, other owner.
     */
    private function stranger(string $by): string
    {
        return $by === 'phone' ? '966509999999' : 'attacker@example.test';
    }

    private function sendCode(string $login): string
    {
        return $this->postJson('/api/v1/client/auth/forgot-password', ['login' => $login])
            ->assertOk()->json('data.verification_token');
    }

    private function verify(string $login, string $token)
    {
        return $this->postJson('/api/v1/client/auth/verify', ['login' => $login, 'code' => self::CODE, 'token' => $token]);
    }

    private function reset(string $token)
    {
        return $this->postJson('/api/v1/client/auth/reset-password', [
            'token' => $token, 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ]);
    }

    #[DataProvider('signInModes')]
    public function test_password_cannot_be_reset_before_the_code_is_confirmed(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode]);
        $victim = $this->user('victim');

        $this->reset($this->sendCode($this->login($victim, $by)))->assertStatus(422);

        $this->assertTrue(Hash::check('original-pass', $victim->fresh()->password));
    }

    #[DataProvider('signInModes')]
    public function test_password_is_reset_after_the_code_is_confirmed(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode]);
        $user  = $this->user('owner');
        $login = $this->login($user, $by);
        $token = $this->sendCode($login);

        $this->verify($login, $token)->assertOk();
        $this->reset($token)->assertOk();

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
    }

    #[DataProvider('signInModes')]
    public function test_a_code_sent_to_one_address_does_not_log_in_another(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode]);
        $victim = $this->user('victim');

        $response = $this->verify($this->login($victim, $by), $this->sendCode($this->stranger($by)));

        $response->assertStatus(422);
        $this->assertNull($response->json('data.token'));
        $this->assertNull($victim->fresh()->email_verified_at);
        $this->assertNull($victim->fresh()->phone_verified_at);
    }

    /**
     * An email may differ only in letter case; a phone only in its format (+, spaces, dashes).
     */
    #[DataProvider('signInModes')]
    public function test_the_email_may_differ_only_in_letter_case(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode]);
        $user = $this->user('owner');

        if ($by === 'phone') {
            $variant = '+' . substr($user->phone, 0, 3) . ' ' . substr($user->phone, 3, 2) . '-' . substr($user->phone, 5);
        } else {
            $variant = 'Owner@Example.test';
        }

        $this->verify($variant, $this->sendCode($this->login($user, $by)))->assertOk();
        $this->assertSame(1, User::count());
    }

    #[DataProvider('signInModes')]
    public function test_a_code_never_signs_in_an_admin_but_still_allows_a_password_reset(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode]);
        $admin = $this->user('admin', 'super_admin');
        $login = $this->login($admin, $by);
        $token = $this->sendCode($login);

        $response = $this->verify($login, $token)->assertOk();
        $this->assertNull($response->json('data'));

        $this->reset($token)->assertOk();
    }

    #[DataProvider('signInModes')]
    public function test_a_banned_account_cannot_sign_in_with_a_code(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode]);
        $user = $this->user('banned', 'client', ['is_ban' => true]);
        $login = $this->login($user, $by);

        $response = $this->verify($login, $this->sendCode($login))->assertStatus(422);

        $this->assertNull($response->json('data.token'));
    }

    #[DataProvider('singleFieldModes')]
    public function test_a_field_the_mode_does_not_allow_is_refused_everywhere(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode]);
        $user = $this->user('owner');

        # The field the mode refuses: a phone under email, an email under phone.
        $refused = $by === 'email' ? $user->phone : $user->email;
        $token   = $this->sendCode($this->login($user, $by));

        $this->postJson('/api/v1/client/auth/login', ['login' => $refused, 'password' => 'original-pass'])->assertStatus(422);
        $this->postJson('/api/v1/client/auth/forgot-password', ['login' => $refused])->assertStatus(422);
        $this->verify($refused, $token)->assertStatus(422);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    #[DataProvider('singleFieldModes')]
    public function test_closed_registration_does_not_block_a_reset(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode, 'identity.registration' => 'closed']);
        $user  = $this->user('owner');
        $login = $this->login($user, $by);
        $token = $this->sendCode($login);

        $this->verify($login, $token)->assertOk();
        $this->reset($token)->assertOk();

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
    }
}
