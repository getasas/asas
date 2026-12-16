<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Sign-up keeps the name and the password (as a hash) with the code, and code sign-in is an option.
 * Run under each sign-in mode: email, phone and both (by email and by phone).
 */
class SignUpKeepsDataTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = '1111';

    private const PASSWORD = 'a-good-pass';

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        Notification::fake();
        config(['verification.fixed_code' => self::CODE]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function modes(): array
    {
        return [
            'email'         => ['email', 'email'],
            'phone'         => ['phone', 'phone'],
            'both by email' => ['both', 'email'],
            'both by phone' => ['both', 'phone'],
        ];
    }

    private function value(string $by, string $suffix = '1'): string
    {
        return $by === 'phone' ? '96655000000'.$suffix : "new{$suffix}@example.test";
    }

    private function register(string $mode, string $by, string $suffix = '1', array $extra = [])
    {
        config(['identity.login_field' => $mode]);

        return $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'New Person '.$suffix,
            'password'  => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
            $by         => $this->value($by, $suffix),
            ...($by === 'phone' ? ['phone_code' => '966'] : []),
            ...$extra,
        ]);
    }

    private function verify(string $by, string $token, string $suffix = '1', ?string $code = null)
    {
        return $this->postJson('/api/v1/client/auth/verify', ['login' => $this->value($by, $suffix), 'code' => $code ?? self::CODE, 'token' => $token]);
    }

    private function user(string $name, string $by, array $extra = []): User
    {
        $user = new User;
        $user->forceFill([
            'full_name' => 'Someone',
            'email'     => $name.'@example.test',
            'phone'     => '96650'.str_pad((string) random_int(1, 9999999), 7, '0', STR_PAD_LEFT),
            'password'  => 'original-pass',
            'user_type' => 'client',
            'is_active' => true,
            ...$extra,
        ])->save();

        return $user;
    }

    private function forgot(string $login): string
    {
        return $this->postJson('/api/v1/client/auth/forgot-password', ['login' => $login])->assertOk()->json('data.verification_token');
    }

    #[DataProvider('modes')]
    public function test_sign_up_then_verify_then_password_login_works_with_the_name_stored(string $mode, string $by): void
    {
        $token = $this->register($mode, $by)->assertCreated()->json('data.verification_token');

        $response = $this->verify($by, $token)->assertOk();
        $this->assertNotEmpty($response->json('data.token'));
        $this->assertTrue($response->json('data.is_verified'));

        $user = User::query()->where($by, $this->value($by))->firstOrFail();
        $this->assertSame('New Person 1', $user->full_name);

        $this->postJson('/api/v1/client/auth/login', ['login' => $this->value($by), 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.name', 'New Person 1');
    }

    #[DataProvider('modes')]
    public function test_the_plain_password_is_never_stored(string $mode, string $by): void
    {
        $token = $this->register($mode, $by)->assertCreated()->json('data.verification_token');

        $waiting = (string) DB::table('verifications')->where('token', $token)->value('payload');
        $this->assertNotSame('', $waiting);
        $this->assertStringNotContainsString(self::PASSWORD, $waiting);

        $this->verify($by, $token)->assertOk();

        $stored = (string) User::query()->where($by, $this->value($by))->value('password');
        $this->assertNotSame(self::PASSWORD, $stored);
        $this->assertTrue(Hash::check(self::PASSWORD, $stored));
        $this->assertNull(DB::table('verifications')->where('token', $token)->value('payload'));
        $this->assertStringNotContainsString(self::PASSWORD, (string) json_encode(DB::table('verifications')->get()));
    }

    #[DataProvider('modes')]
    public function test_a_second_register_replaces_the_waiting_data(string $mode, string $by): void
    {
        $first = $this->register($mode, $by)->assertCreated()->json('data.verification_token');

        config(['identity.login_field' => $mode]);
        $second = $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'Second Name', 'password' => 'second-pass-1', 'password_confirmation' => 'second-pass-1',
            $by         => $this->value($by),
            ...($by === 'phone' ? ['phone_code' => '966'] : []),
        ])->assertCreated()->json('data.verification_token');

        # The first attempt's data is gone, so its code cannot create the account.
        $this->assertNull(DB::table('verifications')->where('token', $first)->value('payload'));
        $this->verify($by, $first)->assertStatus(422);
        $this->assertSame(0, User::query()->count());

        $this->verify($by, $second)->assertOk();
        $user = User::query()->where($by, $this->value($by))->firstOrFail();
        $this->assertSame('Second Name', $user->full_name);
        $this->assertTrue(Hash::check('second-pass-1', $user->password));
    }

    #[DataProvider('modes')]
    public function test_an_expired_code_creates_nothing(string $mode, string $by): void
    {
        $token = $this->register($mode, $by)->assertCreated()->json('data.verification_token');

        DB::table('verifications')->where('token', $token)->update(['expires_at' => now()->subMinute()]);

        $this->verify($by, $token)->assertStatus(422);
        $this->assertSame(0, User::query()->count());
    }

    public function test_an_identifier_the_code_did_not_go_to_is_not_put_on_the_account(): void
    {
        $token = $this->register('both', 'email', '1', ['phone' => '966551111111', 'phone_code' => '966'])->assertCreated()->json('data.verification_token');

        $this->verify('email', $token)->assertOk();

        $user = User::query()->where('email', $this->value('email'))->firstOrFail();
        $this->assertNull($user->phone);

        # The phone is still free: another person can sign up with it.
        $other = $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'Real Owner', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
            'phone'     => '966551111111', 'phone_code' => '966',
        ])->assertCreated()->json('data.verification_token');

        $this->postJson('/api/v1/client/auth/verify', ['login' => '966551111111', 'code' => self::CODE, 'token' => $other])->assertOk();
        $this->assertSame('Real Owner', User::query()->where('phone', '966551111111')->value('full_name'));
    }

    public function test_a_phone_sign_up_that_also_gives_an_email_keeps_only_the_phone(): void
    {
        $token = $this->register('phone', 'phone', '1', ['email' => 'claimed@example.test'])->assertCreated()->json('data.verification_token');

        $this->verify('phone', $token)->assertOk();

        $this->assertNull(User::query()->where('phone', $this->value('phone'))->value('email'));
    }

    #[DataProvider('modes')]
    public function test_a_wrong_code_creates_nothing(string $mode, string $by): void
    {
        $token = $this->register($mode, $by)->assertCreated()->json('data.verification_token');

        $this->verify($by, $token, '1', '9999')->assertStatus(422);
        $this->assertSame(0, User::query()->count());
    }

    #[DataProvider('modes')]
    public function test_a_code_no_sign_up_produced_creates_no_account(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode]);

        $this->verify($by, $this->forgot($this->value($by)))->assertStatus(422);
        $this->assertSame(0, User::query()->count());
    }

    #[DataProvider('modes')]
    public function test_the_message_names_the_channel_used(string $mode, string $by): void
    {
        $registered = $this->register($mode, $by)->assertCreated();
        $this->assertStringContainsString($by === 'phone' ? 'phone' : 'email', $registered->json('message'));

        $verified = $this->verify($by, $registered->json('data.verification_token'))->assertOk();
        $this->assertStringContainsString($by === 'phone' ? 'Phone' : 'Email', $verified->json('message'));
        $this->assertStringNotContainsString($by === 'phone' ? 'Email' : 'Phone', $verified->json('message'));
    }

    # ── Code sign-in option ───────────────────────────────────────────────────

    #[DataProvider('modes')]
    public function test_code_sign_in_is_off_by_default_so_a_code_only_confirms(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode]);
        $user  = $this->user('owner', $by);
        $login = $by === 'phone' ? $user->phone : $user->email;

        $response = $this->postJson('/api/v1/client/auth/verify', ['login' => $login, 'code' => self::CODE, 'token' => $this->forgot($login)])->assertOk();

        $this->assertNull($response->json('data'));
    }

    #[DataProvider('modes')]
    public function test_code_sign_in_when_on_signs_in_an_existing_account(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode, 'identity.code_signin' => 'on']);
        $user  = $this->user('owner', $by);
        $login = $by === 'phone' ? $user->phone : $user->email;

        $response = $this->postJson('/api/v1/client/auth/verify', ['login' => $login, 'code' => self::CODE, 'token' => $this->forgot($login)])->assertOk();

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertSame($user->id, $response->json('data.id'));
    }

    #[DataProvider('modes')]
    public function test_code_sign_in_when_on_is_refused_for_an_admin(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode, 'identity.code_signin' => 'on']);
        $admin = $this->user('admin', $by, ['user_type' => 'super_admin']);
        $login = $by === 'phone' ? $admin->phone : $admin->email;

        $response = $this->postJson('/api/v1/client/auth/verify', ['login' => $login, 'code' => self::CODE, 'token' => $this->forgot($login)])->assertOk();

        $this->assertNull($response->json('data'));
    }

    #[DataProvider('modes')]
    public function test_code_sign_in_when_on_is_refused_for_a_banned_account(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode, 'identity.code_signin' => 'on']);
        $user  = $this->user('banned', $by, ['is_ban' => true]);
        $login = $by === 'phone' ? $user->phone : $user->email;

        $response = $this->postJson('/api/v1/client/auth/verify', ['login' => $login, 'code' => self::CODE, 'token' => $this->forgot($login)])->assertStatus(422);

        $this->assertNull($response->json('data.token'));
    }

    #[DataProvider('modes')]
    public function test_code_sign_in_when_on_is_refused_for_another_address(string $mode, string $by): void
    {
        config(['identity.login_field' => $mode, 'identity.code_signin' => 'on']);
        $victim = $this->user('victim', $by);
        $login  = $by === 'phone' ? $victim->phone : $victim->email;

        $response = $this->postJson('/api/v1/client/auth/verify', ['login' => $login, 'code' => self::CODE, 'token' => $this->forgot($this->value($by, '7'))])->assertStatus(422);

        $this->assertNull($response->json('data.token'));
    }

    public function test_code_sign_in_respects_the_auth_rate_limit(): void
    {
        config(['identity.login_field' => 'email', 'identity.code_signin' => 'on', 'rate-limit.auth_per_minute' => 2]);
        $user = $this->user('owner', 'email');

        $token = $this->forgot($user->email);

        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/v1/client/auth/verify', ['login' => $user->email, 'code' => '0000', 'token' => $token]);
        }

        $this->postJson('/api/v1/client/auth/verify', ['login' => $user->email, 'code' => self::CODE, 'token' => $token])->assertStatus(429);
    }
}
