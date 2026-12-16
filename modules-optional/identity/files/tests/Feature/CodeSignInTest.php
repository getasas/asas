<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Verification\Models\Verification;
use Modules\Verification\Notifications\SendEmailVerification;
use Modules\Verification\Notifications\SendPhoneVerification;
use Tests\Concerns\PinsBootEnv;
use Tests\TestCase;

/**
 * identity.signup=code: people sign up and sign in with a one-time code and no password. Sign-in by code is its own
 * pair of routes: it never creates an account, never says whether one exists, and a code of one purpose or door
 * never completes another. The app is booted with signup=code (the routes exist only then).
 */
class CodeSignInTest extends TestCase
{
    use PinsBootEnv, RefreshDatabase;

    private const CODE = '111111';

    /** @var array<string, string> */
    protected array $bootEnv = ['IDENTITY_SIGNUP' => 'code'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        Notification::fake();
        config([
            'identity.login_field'        => 'both',
            'identity.registration'       => 'open',
            'identity.code_signin'        => 'off',
            'verification.fixed_code'     => self::CODE,
            'rate-limit.login_per_minute' => 0,
            'rate-limit.auth_per_minute'  => 0,
        ]);
    }

    # ── Helpers ───────────────────────────────────────────────────────────────

    /** Each call starts like a new HTTP request. */
    private function api(string $uri, array $data = [], array $headers = [], string $ip = '127.0.0.1')
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->flushHeaders();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/client/auth/'.$uri, $data, $headers);
    }

    private function account(array $extra = []): User
    {
        $user = new User;
        $user->forceFill([
            'full_name' => 'Owner', 'email' => 'owner@example.test', 'phone' => '966500000021', 'phone_code' => '966',
            'password'  => null, 'user_type' => 'client', 'is_active' => true,
            ...$extra,
        ])->save();

        return $user;
    }

    private function ask(string $login, string $ip = '127.0.0.1')
    {
        return $this->api('login-code', ['login' => $login], [], $ip);
    }

    private function confirm(string $login, string $token, string $code = self::CODE, array $headers = [])
    {
        return $this->api('login-code/verify', ['login' => $login, 'code' => $code, 'token' => $token], $headers);
    }

    # ── Sign-up without a password ────────────────────────────────────────────

    public function test_sign_up_takes_no_password_and_a_confirmed_code_makes_the_account_and_signs_in(): void
    {
        $token = $this->api('register', ['full_name' => 'New Person', 'phone' => '0500000041', 'phone_code' => '966'])
            ->assertCreated()->json('data.verification_token');

        Notification::assertSentOnDemandTimes(SendPhoneVerification::class, 1);

        $response = $this->api('verify', ['login' => '0500000041', 'code' => self::CODE, 'token' => $token])->assertOk();

        $this->assertNotEmpty($response->json('data.token'));
        $user = User::query()->where('phone', '966500000041')->firstOrFail();
        $this->assertNull($user->password);
        $this->assertNotNull($user->phone_verified_at);
    }

    public function test_a_password_sent_with_the_sign_up_is_ignored_and_never_stored(): void
    {
        $token = $this->api('register', [
            'full_name' => 'New Person', 'email' => 'new@example.test', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ])->assertCreated()->json('data.verification_token');

        $this->api('verify', ['login' => 'new@example.test', 'code' => self::CODE, 'token' => $token])->assertOk();

        $this->assertNull(User::query()->where('email', 'new@example.test')->value('password'));
        $this->api('login', ['login' => 'new@example.test', 'password' => 'a-good-pass'])->assertStatus(422);
    }

    public function test_a_token_of_a_sign_up_cannot_be_used_to_sign_in_and_the_other_way_round(): void
    {
        $this->account();
        $signUp = $this->api('register', ['full_name' => 'Other', 'email' => 'other@example.test'])->json('data.verification_token');
        $this->confirm('other@example.test', $signUp)->assertStatus(422);

        $loginToken = $this->ask('owner@example.test')->json('data.verification_token');
        $this->api('verify', ['login' => 'owner@example.test', 'code' => self::CODE, 'token' => $loginToken])->assertStatus(422);
        $this->assertNull(User::query()->where('email', 'other@example.test')->first());
    }

    # ── Sign-in by code ───────────────────────────────────────────────────────

    public function test_a_known_account_gets_a_code_and_the_code_signs_it_in(): void
    {
        $this->account();

        $token = $this->ask('owner@example.test')->assertOk()->json('data.verification_token');
        Notification::assertSentOnDemandTimes(SendEmailVerification::class, 1);

        $response = $this->confirm('owner@example.test', $token)->assertOk();
        $jwt = $response->json('data.token');

        $this->assertNotEmpty($jwt);
        $this->assertSame('owner@example.test', $response->json('data.email'));
        $this->api('logout', [], ['Authorization' => 'Bearer '.$jwt])->assertOk();
    }

    public function test_a_phone_signs_in_in_any_usual_form(): void
    {
        $this->account();

        $token = $this->ask('0500000021')->assertOk()->json('data.verification_token');
        Notification::assertSentOnDemandTimes(SendPhoneVerification::class, 1);

        $this->confirm('+966 50 000 0021', $token)->assertOk();
    }

    public function test_a_number_of_another_accepted_country_signs_in_with_its_country_code(): void
    {
        config(['verification.phone.countries' => ['966', '971']]);
        $this->account(['email' => 'emirati@example.test', 'phone' => '971501234567', 'phone_code' => '971']);

        $token = $this->api('login-code', ['login' => '0501234567', 'phone_code' => '971'])->assertOk()->json('data.verification_token');
        $this->assertSame('971', Verification::query()->where('token', $token)->value('phone_code'));

        $this->api('login-code/verify', ['login' => '0501234567', 'phone_code' => '971', 'code' => self::CODE, 'token' => $token])->assertOk();

        # The same local number with no country code is the first country's: no account, no code, the same answer.
        $answer = $this->ask('0501234567');
        $this->assertSame(0, Verification::query()->where('target', '966501234567')->count());
        $answer->assertOk();
    }

    public function test_an_unknown_number_creates_no_account_and_is_answered_like_a_known_one(): void
    {
        $this->account();
        $known   = $this->ask('owner@example.test');
        $unknown = $this->ask('nobody@example.test');

        $this->assertSame($known->status(), $unknown->status());
        $this->assertSame($known->json('message'), $unknown->json('message'));
        $this->assertSame(array_keys($known->json('data')), array_keys($unknown->json('data')));
        $this->assertSame(strlen((string) $known->json('data.verification_token')), strlen((string) $unknown->json('data.verification_token')));
        $this->assertSame($known->headers->get('Content-Type'), $unknown->headers->get('Content-Type'));
        $this->assertSame(0, Verification::query()->where('target', 'nobody@example.test')->count());
        Notification::assertSentOnDemandTimes(SendEmailVerification::class, 1);

        $this->confirm('nobody@example.test', $unknown->json('data.verification_token'))->assertStatus(422);
        $this->assertNull(User::query()->where('email', 'nobody@example.test')->first());
    }

    public function test_an_account_that_may_not_sign_in_is_answered_like_a_known_one_and_gets_no_code(): void
    {
        $this->account();
        $known = $this->ask('owner@example.test');

        $cases = [
            'banned'   => ['email' => 'banned@example.test', 'phone' => '966500000022', 'is_ban' => true],
            'inactive' => ['email' => 'inactive@example.test', 'phone' => '966500000023', 'is_active' => false],
            'admin'    => ['email' => 'staff@example.test', 'phone' => '966500000024', 'user_type' => 'supervisor'],
        ];

        foreach ($cases as $name => $extra) {
            $this->account($extra);
            $answer = $this->ask($extra['email']);

            $this->assertSame($known->status(), $answer->status(), $name);
            $this->assertSame($known->json('message'), $answer->json('message'), $name);
            $this->assertSame(array_keys($known->json('data')), array_keys($answer->json('data')), $name);
            $this->assertSame(0, Verification::query()->where('target', $extra['email'])->count(), $name);
        }

        Notification::assertSentOnDemandTimes(SendEmailVerification::class, 1);
    }

    public function test_sends_are_counted_the_same_for_a_known_and_an_unknown_address(): void
    {
        $this->account();

        foreach (['owner@example.test', 'nobody@example.test'] as $login) {
            foreach (range(1, 3) as $i) {
                $this->ask($login, "10.0.0.{$i}")->assertOk();
            }

            $this->ask($login, '10.0.0.9')->assertStatus(429)->assertHeader('Retry-After');
        }
    }

    public function test_the_route_limits_apply(): void
    {
        config(['rate-limit.auth_per_minute' => 2, 'verification.limits.per_target_10_minutes' => 0, 'verification.limits.per_target_day' => 0, 'verification.limits.per_ip_hour' => 0]);

        $this->ask('nobody@example.test')->assertOk();
        $this->ask('nobody2@example.test')->assertOk();
        $this->ask('nobody3@example.test')->assertStatus(429);
    }

    public function test_the_confirm_route_limits_wrong_guesses_per_login_and_ip(): void
    {
        config(['rate-limit.login_per_minute' => 3]);

        foreach (range(1, 3) as $i) {
            $this->confirm('owner@example.test', 'made-up-token', '000000')->assertStatus(422);
        }

        $this->confirm('owner@example.test', 'made-up-token', '000000')->assertStatus(429);
    }

    public function test_a_code_is_single_use(): void
    {
        $this->account();
        $token = $this->ask('owner@example.test')->json('data.verification_token');

        $this->confirm('owner@example.test', $token)->assertOk();
        $this->confirm('owner@example.test', $token)->assertStatus(422);
    }

    public function test_a_code_expires(): void
    {
        $this->account();
        $token = $this->ask('owner@example.test')->json('data.verification_token');

        $this->travel(11)->minutes();

        $this->confirm('owner@example.test', $token)->assertStatus(422);
        $this->travelBack();
    }

    public function test_three_wrong_tries_kill_the_code(): void
    {
        $this->account();
        $token = $this->ask('owner@example.test')->json('data.verification_token');

        foreach (range(1, 3) as $i) {
            $this->confirm('owner@example.test', $token, '999999')->assertStatus(422);
        }

        $this->confirm('owner@example.test', $token)->assertStatus(422);
    }

    public function test_every_failure_is_the_same_answer(): void
    {
        $this->account();
        $token = $this->ask('owner@example.test')->json('data.verification_token');

        $answers = [
            $this->confirm('owner@example.test', $token, '999999'),
            $this->confirm('owner@example.test', 'made-up-token'),
            $this->confirm('someone-else@example.test', $token),
            $this->confirm('not a login', $token),
        ];

        foreach ($answers as $answer) {
            $answer->assertStatus(422);
            $this->assertSame($answers[0]->json(), $answer->json());
        }
    }

    public function test_an_account_banned_after_the_code_was_sent_is_refused(): void
    {
        $user  = $this->account();
        $token = $this->ask('owner@example.test')->json('data.verification_token');

        $user->forceFill(['is_ban' => true])->save();

        $this->confirm('owner@example.test', $token)->assertStatus(422);
    }

    public function test_an_admin_account_never_signs_in_at_the_client_door(): void
    {
        $this->account(['user_type' => 'supervisor']);

        $token = $this->ask('owner@example.test')->assertOk()->json('data.verification_token');

        Notification::assertSentOnDemandTimes(SendEmailVerification::class, 0);
        Notification::assertSentOnDemandTimes(SendPhoneVerification::class, 0);
        $this->confirm('owner@example.test', $token)->assertStatus(422);
    }

    public function test_a_code_row_with_no_purpose_never_signs_in(): void
    {
        $this->account(['password' => 'original-pass']);
        $token = $this->api('forgot-password', ['login' => 'owner@example.test'])->json('data.verification_token');
        $this->assertNull(Verification::query()->where('token', $token)->value('purpose'));

        $this->confirm('owner@example.test', $token)->assertStatus(422);

        # The same row made before the purpose column existed: no purpose either.
        $this->assertDatabaseHas('verifications', ['token' => $token]);
    }

    public function test_a_sign_in_code_never_completes_a_reset_a_resend_or_the_old_verify(): void
    {
        $this->account(['password' => 'original-pass']);
        $token = $this->ask('owner@example.test')->json('data.verification_token');

        $this->api('verify', ['login' => 'owner@example.test', 'code' => self::CODE, 'token' => $token])->assertStatus(422);
        $this->api('reset-password', ['token' => $token, 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])->assertStatus(422);
        $this->api('resend-code', ['token' => $token])->assertStatus(422);
        $this->api('login', ['login' => 'owner@example.test', 'password' => 'original-pass'])->assertOk();
    }

    public function test_the_stored_code_belongs_to_its_purpose(): void
    {
        $this->account();
        $token = $this->ask('owner@example.test')->json('data.verification_token');

        $row = Verification::query()->where('token', $token)->firstOrFail();
        $this->assertSame('login', $row->purpose);

        # Moving the row to another purpose does not make the code work there: the purpose is part of the hash.
        $row->forceFill(['purpose' => null])->save();
        $this->api('verify', ['login' => 'owner@example.test', 'code' => self::CODE, 'token' => $token])->assertStatus(422);
    }

    # ── What stays ────────────────────────────────────────────────────────────

    public function test_an_account_with_a_password_can_still_sign_in_with_it(): void
    {
        $this->account(['password' => 'original-pass']);

        $this->api('login', ['login' => 'owner@example.test', 'password' => 'original-pass'])->assertOk();
    }

    public function test_forgot_password_gives_a_code_only_account_nothing(): void
    {
        $this->account();
        $withPassword = $this->account(['email' => 'pw@example.test', 'phone' => '966500000026', 'password' => 'original-pass']);

        $a = $this->api('forgot-password', ['login' => 'owner@example.test'])->assertOk();
        Notification::assertNothingSent();

        $b = $this->api('forgot-password', ['login' => 'pw@example.test'])->assertOk();
        Notification::assertSentOnDemandTimes(SendEmailVerification::class, 1);

        $this->assertSame($a->json('message'), $b->json('message'));
        $this->assertNotNull($withPassword);
    }

    public function test_closed_registration_still_closes_the_sign_up(): void
    {
        config(['identity.registration' => 'closed']);

        $this->api('register', ['full_name' => 'New', 'email' => 'new@example.test'])->assertStatus(403);
    }

    public function test_the_failure_answer_is_in_arabic_on_request(): void
    {
        $arabic  = $this->confirm('owner@example.test', 'made-up-token', self::CODE, ['Accept-Language' => 'ar']);
        $english = $this->confirm('owner@example.test', 'made-up-token', self::CODE, ['Accept-Language' => 'en']);

        $this->assertSame('الرمز غير صالح. يرجى طلب رمز جديد.', $arabic->json('message'));
        $this->assertSame('The code is not valid. Please request a new one.', $english->json('message'));
    }
}
