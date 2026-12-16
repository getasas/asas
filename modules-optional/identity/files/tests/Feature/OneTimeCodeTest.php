<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Verification\Models\Verification;
use Modules\Verification\Notifications\SendEmailVerification;
use Tests\TestCase;

/**
 * One-time codes cannot be guessed or pumped: one live code per address, a few tries per code, capped sends,
 * hashed storage, nothing sent to an address with no account, one stored form per phone and email.
 */
class OneTimeCodeTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = '111111';

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        Notification::fake();
        config([
            'verification.fixed_code'    => self::CODE,
            'identity.login_field'       => 'both',
            'rate-limit.auth_per_minute' => 0, // the route limit is tested elsewhere; these tests reach the code caps
        ]);
    }

    private function account(string $email = 'owner@example.test', string $phone = '966500000021'): User
    {
        $user = new User;
        $user->forceFill([
            'full_name' => 'Owner', 'email' => $email, 'phone' => $phone, 'phone_code' => '966',
            'password'  => 'original-pass', 'user_type' => 'client', 'is_active' => true,
        ])->save();

        return $user;
    }

    private function forgot(string $login, string $ip = '127.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/client/auth/forgot-password', ['login' => $login]);
    }

    private function verify(string $login, string $token, string $code = self::CODE)
    {
        return $this->postJson('/api/v1/client/auth/verify', ['login' => $login, 'code' => $code, 'token' => $token]);
    }

    public function test_a_new_code_for_an_address_kills_the_older_one(): void
    {
        $this->account();
        $first  = $this->forgot('owner@example.test')->assertOk()->json('data.verification_token');
        $second = $this->forgot('owner@example.test')->assertOk()->json('data.verification_token');

        $this->verify('owner@example.test', $first)->assertStatus(422);
        $this->verify('owner@example.test', $second)->assertOk();
    }

    public function test_three_wrong_tries_kill_the_code_even_for_the_right_code(): void
    {
        $this->account();
        $token = $this->forgot('owner@example.test')->json('data.verification_token');

        foreach (range(1, 3) as $try) {
            $this->verify('owner@example.test', $token, '999999')->assertStatus(422);
        }

        $this->verify('owner@example.test', $token)->assertStatus(422);
    }

    public function test_resend_gives_a_new_working_code_after_a_dead_one(): void
    {
        $this->account();
        $token = $this->forgot('owner@example.test')->json('data.verification_token');
        foreach (range(1, 3) as $try) {
            $this->verify('owner@example.test', $token, '999999');
        }

        $this->postJson('/api/v1/client/auth/resend-code', ['token' => $token])->assertOk();

        $this->verify('owner@example.test', $token)->assertOk();
    }

    public function test_sends_to_one_address_are_capped_even_from_new_ips(): void
    {
        $this->account();

        foreach (range(1, 3) as $i) {
            $this->forgot('owner@example.test', "10.0.0.{$i}")->assertOk();
        }

        $this->forgot('owner@example.test', '10.0.0.9')->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_sends_from_one_ip_are_capped_across_addresses(): void
    {
        config(['verification.limits.per_ip_hour' => 5]);

        foreach (range(1, 5) as $i) {
            $this->account("u{$i}@example.test", '96650000010'.$i);
            $this->forgot("u{$i}@example.test", '10.0.0.1')->assertOk();
        }

        $this->account('u6@example.test', '966500000106');
        $this->forgot('u6@example.test', '10.0.0.1')->assertStatus(429);
    }

    public function test_an_address_with_no_account_gets_the_same_answer_and_nothing_is_sent(): void
    {
        $known   = $this->account();
        $answer  = $this->forgot('owner@example.test')->assertOk();
        $unknown = $this->forgot('nobody@example.test')->assertOk();

        $this->assertSame($answer->json('message'), $unknown->json('message'));
        $this->assertTrue(is_string($unknown->json('data.verification_token')) && $unknown->json('data.verification_token') !== '');
        $this->assertSame(0, Verification::query()->where('target', 'nobody@example.test')->count());
        Notification::assertSentOnDemandTimes(SendEmailVerification::class, 1);
        $this->assertNotNull($known);
    }

    public function test_codes_are_stored_hashed(): void
    {
        $this->account();
        $token = $this->forgot('owner@example.test')->json('data.verification_token');

        $stored = (string) Verification::query()->where('token', $token)->value('code');

        $this->assertNotSame(self::CODE, $stored);
        $this->assertSame(64, strlen($stored));
    }

    public function test_a_phone_outside_the_accepted_country_is_refused(): void
    {
        $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'Abroad', 'phone' => '01012345678', 'phone_code' => '20',
            'password'  => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ])->assertStatus(422);

        $this->forgot('+201012345678')->assertStatus(422);
        $this->assertSame(0, Verification::query()->count());
    }

    public function test_every_usual_phone_form_is_one_account(): void
    {
        $token = $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'Local', 'phone' => '0500000031', 'phone_code' => '966',
            'password'  => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ])->assertCreated()->json('data.verification_token');

        $this->verify('+966 50 000 0031', $token)->assertOk();
        $this->assertDatabaseHas('users', ['phone' => '966500000031']);

        foreach (['966500000031', '00966500000031', '500000031'] as $form) {
            $this->postJson('/api/v1/client/auth/register', [
                'full_name' => 'Again', 'phone' => $form, 'phone_code' => '966',
                'password'  => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/client/auth/login', ['login' => '0500000031', 'password' => 'a-good-pass'])->assertOk();
    }

    public function test_an_email_is_one_account_whatever_its_case(): void
    {
        $token = $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'Cased', 'email' => '  Mixed.Case@Example.TEST ',
            'password'  => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ])->assertCreated()->json('data.verification_token');

        $this->verify('MIXED.case@example.test', $token)->assertOk();
        $this->assertDatabaseHas('users', ['email' => 'mixed.case@example.test']);

        $this->postJson('/api/v1/client/auth/login', ['login' => 'Mixed.Case@example.test', 'password' => 'a-good-pass'])->assertOk();
    }
}
