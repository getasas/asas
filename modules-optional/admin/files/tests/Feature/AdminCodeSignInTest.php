<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Verification\Facades\VerificationFacade;
use Modules\Verification\Models\Verification;
use Modules\Verification\Notifications\SendEmailVerification;
use Modules\Verification\Notifications\SendPhoneVerification;
use Tests\Concerns\PinsBootEnv;
use Tests\TestCase;

/**
 * identity.admin-login=code: the admin panel signs in with a one-time code and has no password route. The app is
 * booted with admin-login=code (and the client code routes on, to test the two doors against each other).
 * A request never creates an account, never says whether an admin exists; a code of one door never opens the other.
 */
class AdminCodeSignInTest extends TestCase
{
    use PinsBootEnv, RefreshDatabase;

    private const CODE = '111111';

    /** @var array<string, string> */
    protected array $bootEnv = ['IDENTITY_ADMIN_LOGIN' => 'code', 'IDENTITY_CODE_SIGNIN' => 'on'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();
        Notification::fake();
        config([
            'identity.login_field'        => 'email',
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
        $this->app->forgetInstance('tymon.jwt.auth');
        $this->flushHeaders();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/'.$uri, $data, $headers);
    }

    private function ask(string $login, string $ip = '127.0.0.1')
    {
        return $this->api('admin/auth/login-code', ['login' => $login], [], $ip);
    }

    private function confirm(string $login, string $token, string $code = self::CODE, array $headers = [])
    {
        return $this->api('admin/auth/login-code/verify', ['login' => $login, 'code' => $code, 'token' => $token], $headers);
    }

    private function user(array $extra): User
    {
        $user = new User;
        $user->forceFill([
            'full_name' => 'Someone', 'phone_code' => '966', 'password' => null, 'is_active' => true, ...$extra,
        ])->save();

        return $user;
    }

    # ── The password route is gone ─────────────────────────────────────────────

    public function test_there_is_no_admin_password_route(): void
    {
        $this->api('admin/auth/login', ['login' => 'admin@info.com', 'password' => '12345678'])->assertNotFound();
    }

    # ── Sign-in ───────────────────────────────────────────────────────────────

    public function test_an_admin_gets_a_code_by_email_and_signs_in_with_it(): void
    {
        $token = $this->ask('admin@info.com')->assertOk()->json('data.verification_token');
        Notification::assertSentOnDemandTimes(SendEmailVerification::class, 1);

        $response = $this->confirm('admin@info.com', $token)->assertOk();
        $jwt      = $response->json('data.token');

        $this->assertNotEmpty($jwt);
        $this->assertSame('admin@info.com', $response->json('data.email'));

        # The token opens the admin panel.
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->flushHeaders();
        $this->withToken($jwt)->getJson('/api/v1/admin/profile')->assertOk();
    }

    public function test_an_admin_signs_in_by_phone_whatever_the_app_sign_in_mode_is(): void
    {
        # identity.signin is `email` here: the admin panel still takes a phone.
        $token = $this->ask('0500000001')->assertOk()->json('data.verification_token');
        Notification::assertSentOnDemandTimes(SendPhoneVerification::class, 1);

        $this->confirm('+966500000001', $token)->assertOk();
    }

    public function test_a_supervisor_signs_in_too(): void
    {
        $token = $this->ask('supervisor@info.com')->json('data.verification_token');

        $this->confirm('supervisor@info.com', $token)->assertOk()->assertJsonPath('data.email', 'supervisor@info.com');
    }

    # ── No enumeration, no account made ───────────────────────────────────────

    public function test_an_unknown_admin_is_answered_like_a_known_one_and_never_created(): void
    {
        $known   = $this->ask('admin@info.com');
        $unknown = $this->ask('nobody@example.test');

        $this->assertSame($known->status(), $unknown->status());
        $this->assertSame($known->json('message'), $unknown->json('message'));
        $this->assertSame(array_keys($known->json('data')), array_keys($unknown->json('data')));
        $this->assertSame($known->headers->get('Content-Type'), $unknown->headers->get('Content-Type'));
        $this->assertSame(0, Verification::query()->where('target', 'nobody@example.test')->count());
        Notification::assertSentOnDemandTimes(SendEmailVerification::class, 1);

        $this->confirm('nobody@example.test', $unknown->json('data.verification_token'))->assertStatus(422);
        $this->assertNull(User::query()->where('email', 'nobody@example.test')->first());
    }

    public function test_a_client_a_suspended_admin_and_a_blocked_admin_are_answered_alike_and_get_no_code(): void
    {
        $this->user(['email' => 'inactive@example.test', 'phone' => '966500000031', 'user_type' => 'supervisor', 'is_active' => false]);
        $this->user(['email' => 'banned@example.test', 'phone' => '966500000032', 'user_type' => 'supervisor', 'is_ban' => true]);

        $known = $this->ask('admin@info.com');

        foreach (['client@info.com', 'inactive@example.test', 'banned@example.test'] as $login) {
            $answer = $this->ask($login);

            $this->assertSame($known->status(), $answer->status(), $login);
            $this->assertSame($known->json('message'), $answer->json('message'), $login);
            $this->assertSame(array_keys($known->json('data')), array_keys($answer->json('data')), $login);
            $this->assertSame(0, Verification::query()->where('target', $login)->count(), $login);
        }

        Notification::assertSentOnDemandTimes(SendEmailVerification::class, 1);
    }

    public function test_sends_are_counted_the_same_for_a_known_and_an_unknown_address(): void
    {
        foreach (['admin@info.com', 'nobody@example.test'] as $login) {
            foreach (range(1, 3) as $i) {
                $this->ask($login, "10.0.0.{$i}")->assertOk();
            }

            $this->ask($login, '10.0.0.9')->assertStatus(429)->assertHeader('Retry-After');
        }
    }

    # ── The code ──────────────────────────────────────────────────────────────

    public function test_a_code_is_single_use_and_expires_and_dies_after_three_wrong_tries(): void
    {
        $token = $this->ask('admin@info.com')->json('data.verification_token');
        $this->confirm('admin@info.com', $token)->assertOk();
        $this->confirm('admin@info.com', $token)->assertStatus(422);

        $token = $this->ask('admin@info.com', '10.0.0.2')->json('data.verification_token');
        $this->travel(11)->minutes();
        $this->confirm('admin@info.com', $token)->assertStatus(422);
        $this->travelBack();

        $token = $this->ask('admin@info.com', '10.0.0.3')->json('data.verification_token');
        foreach (range(1, 3) as $i) {
            $this->confirm('admin@info.com', $token, '999999')->assertStatus(422);
        }
        $this->confirm('admin@info.com', $token)->assertStatus(422);
    }

    public function test_every_failure_is_the_same_answer(): void
    {
        $token = $this->ask('admin@info.com')->json('data.verification_token');

        $answers = [
            $this->confirm('admin@info.com', $token, '999999'),
            $this->confirm('admin@info.com', 'made-up-token'),
            $this->confirm('nobody@example.test', $token),
        ];

        foreach ($answers as $answer) {
            $answer->assertStatus(422);
            $this->assertSame($answers[0]->json('message'), $answer->json('message'));
        }
    }

    public function test_an_admin_blocked_after_the_code_was_sent_is_refused(): void
    {
        $token = $this->ask('admin@info.com')->json('data.verification_token');
        User::query()->where('email', 'admin@info.com')->update(['is_ban' => true]);

        $this->confirm('admin@info.com', $token)->assertStatus(422);
    }

    # ── The two doors never open each other ───────────────────────────────────

    public function test_an_admin_code_never_signs_a_client_in_and_the_other_way_round(): void
    {
        # The admin door's code at the client door (the client routes exist: code-signin is on).
        $adminToken = $this->ask('admin@info.com')->json('data.verification_token');
        $this->api('client/auth/login-code/verify', ['login' => 'admin@info.com', 'code' => self::CODE, 'token' => $adminToken])->assertStatus(422);

        # A client's code at the admin door.
        $clientToken = $this->api('client/auth/login-code', ['login' => 'client@info.com'])->json('data.verification_token');
        $this->confirm('client@info.com', $clientToken)->assertStatus(422);

        # And the client's own code still works at its own door: nothing above used it up by mistake.
        $this->api('client/auth/login-code/verify', ['login' => 'client@info.com', 'code' => self::CODE, 'token' => $clientToken])->assertOk();
    }

    public function test_the_client_door_never_signs_an_admin_in(): void
    {
        $this->api('client/auth/login-code', ['login' => 'admin@info.com'])->assertOk();

        $this->assertSame(0, Verification::query()->where('target', 'admin@info.com')->count());
    }

    public function test_a_code_without_a_purpose_never_signs_an_admin_in(): void
    {
        # A row like those made before the purpose column existed: no purpose.
        $token = (string) generateVerificationToken('old');
        VerificationFacade::send('email', 'admin@info.com', $token, '966');

        $this->assertNull(Verification::query()->where('token', $token)->value('purpose'));
        $this->confirm('admin@info.com', $token)->assertStatus(422);
    }

    public function test_a_password_reset_code_never_signs_an_admin_in(): void
    {
        $token = $this->api('client/auth/forgot-password', ['login' => 'admin@info.com'])->json('data.verification_token');

        $this->confirm('admin@info.com', (string) $token)->assertStatus(422);
    }

    # ── Admins without a password ─────────────────────────────────────────────

    public function test_a_supervisor_can_be_created_without_a_password(): void
    {
        $role = \App\Models\Role::query()->firstOrFail();

        $token = $this->ask('admin@info.com')->json('data.verification_token');
        $jwt   = $this->confirm('admin@info.com', $token)->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->flushHeaders();

        $this->withToken($jwt)->postJson('/api/v1/admin/supervisors', [
            'full_name' => 'No Password', 'email' => 'nopass@example.test', 'role_id' => $role->id,
        ])->assertCreated();

        $this->assertNull(User::query()->where('email', 'nopass@example.test')->value('password'));
    }

    public function test_an_admin_with_no_password_cannot_change_it(): void
    {
        $user = $this->user(['email' => 'nopass@example.test', 'phone' => '966500000033', 'user_type' => 'super_admin', 'is_active' => true]);

        $token = $this->ask('nopass@example.test')->json('data.verification_token');
        $jwt   = $this->confirm('nopass@example.test', $token)->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->flushHeaders();

        $this->withToken($jwt)->postJson('/api/v1/admin/profile/change-password', [
            'current_password' => 'whatever', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password',
        ])->assertStatus(422)->assertJsonPath('message', 'This account has no password.');

        $this->assertNull($user->fresh()->password);
    }

    # ── Arabic ────────────────────────────────────────────────────────────────

    public function test_the_failure_answers_in_arabic(): void
    {
        $this->confirm('admin@info.com', 'made-up-token', self::CODE, ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'الرمز غير صالح. يرجى طلب رمز جديد.');
    }
}
