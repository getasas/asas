<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Verification\Models\Verification;
use Tests\TestCase;

/**
 * identity.phone-countries: sign-up, sign-in and codes with numbers of more than one country. The countries are set
 * in config (read at each call). With the default nothing changes, which PhoneCountriesTest (unit) pins number by number.
 */
class PhoneCountriesTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = '111111';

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
            'verification.phone.countries' => ['966', '971'],
            'rate-limit.login_per_minute' => 0,
            'rate-limit.auth_per_minute'  => 0,
        ]);
    }

    private function api(string $uri, array $data = [], array $headers = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->flushHeaders();

        return $this->postJson('/api/v1/client/auth/'.$uri, $data, $headers);
    }

    private function signUp(string $phone, string $phoneCode, string $name = 'New Person')
    {
        $token = $this->api('register', [
            'full_name' => $name, 'phone' => $phone, 'phone_code' => $phoneCode, 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ])->assertCreated()->json('data.verification_token');

        # The app sends the country code beside a number it typed without one (here and at every sign-in call).
        return $this->api('verify', ['login' => $phone, 'phone_code' => $phoneCode, 'code' => self::CODE, 'token' => $token]);
    }

    public function test_a_uae_number_signs_up_and_is_stored_with_its_country(): void
    {
        $this->signUp('+971 50 123 4567', '971')->assertOk();

        $user = User::query()->where('phone', '971501234567')->firstOrFail();
        $this->assertSame('971', $user->phone_code);
    }

    public function test_the_code_is_made_for_the_number_s_own_country(): void
    {
        $this->api('register', ['full_name' => 'A', 'phone' => '0501234567', 'phone_code' => '971', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass'])->assertCreated();

        $this->assertSame('971', Verification::query()->where('target', '971501234567')->value('phone_code'));
    }

    public function test_the_same_local_number_in_two_countries_is_two_accounts(): void
    {
        $this->signUp('500000050', '966', 'Saudi')->assertOk();
        $this->signUp('500000050', '971', 'Emirati')->assertOk();

        $this->assertSame(['966500000050', '971500000050'], User::query()->orderBy('phone')->pluck('phone')->all());
        $this->assertSame(['966', '971'], User::query()->orderBy('phone')->pluck('phone_code')->all());
    }

    public function test_one_number_written_two_ways_is_one_account(): void
    {
        $this->signUp('+971 50 123 4567', '971')->assertOk();

        $this->api('register', [
            'full_name' => 'Again', 'phone' => '00971501234567', 'phone_code' => '971', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ])->assertStatus(422);
        $this->api('register', [
            'full_name' => 'Again', 'phone' => '0501234567', 'phone_code' => '971', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ])->assertStatus(422);

        $this->assertSame(1, User::query()->count());
    }

    public function test_a_number_signs_in_in_any_usual_form_of_its_country(): void
    {
        $this->signUp('+971501234567', '971')->assertOk();

        foreach (['+971501234567', '00971501234567', '971501234567', '+971 50 123 4567'] as $form) {
            $this->api('login', ['login' => $form, 'password' => 'a-good-pass'])->assertOk();
        }

        # A local form with no country code is read as the first country of the list (Saudi Arabia): another number.
        $this->api('login', ['login' => '0501234567', 'password' => 'a-good-pass'])->assertStatus(422);
    }

    public function test_a_local_number_with_its_country_code_beside_it_signs_in_and_gets_a_code(): void
    {
        $this->signUp('0501234567', '971')->assertOk();

        $this->api('login', ['login' => '0501234567', 'phone_code' => '971', 'password' => 'a-good-pass'])->assertOk();

        $token = $this->api('forgot-password', ['login' => '0501234567', 'phone_code' => '971'])->assertOk()->json('data.verification_token');
        $this->assertSame('971', Verification::query()->where('token', $token)->value('phone_code'));
    }

    public function test_a_country_code_that_does_not_fit_the_number_is_refused(): void
    {
        $this->api('register', ['full_name' => 'A', 'phone' => '+971501234567', 'phone_code' => '966', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass'])->assertStatus(422);
        $this->api('register', ['full_name' => 'A', 'phone' => '0501234567', 'phone_code' => '965', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass'])->assertStatus(422);
    }

    public function test_a_number_of_a_country_outside_the_list_gets_one_generic_answer(): void
    {
        $answers = [];

        foreach (['+965 5123 4567', '+20 100 123 4567', '+44 7911 123456', '+999 123 456 789'] as $phone) {
            $response = $this->api('register', ['full_name' => 'A', 'phone' => $phone, 'phone_code' => '971', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass'])->assertStatus(422);
            $answers[] = $response->json('message');
        }

        $this->assertCount(1, array_unique($answers));
        $this->assertSame(0, User::query()->count());
    }

    public function test_rows_stored_by_todays_rules_still_sign_in_with_countries_added(): void
    {
        (new User)->forceFill([
            'full_name' => 'Old', 'email' => 'old@example.test', 'phone' => '966500000060', 'phone_code' => '966',
            'password'  => 'original-pass', 'user_type' => 'client', 'is_active' => true,
        ])->save();

        foreach (['0500000060', '+966500000060', '500000060'] as $form) {
            $this->api('login', ['login' => $form, 'password' => 'original-pass'])->assertOk();
        }
    }

    public function test_the_default_refuses_a_uae_number(): void
    {
        config(['verification.phone.countries' => ['966']]);

        $this->api('register', ['full_name' => 'A', 'phone' => '+971501234567', 'phone_code' => '971', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass'])->assertStatus(422);
    }

    public function test_the_refusal_is_in_arabic_with_the_header(): void
    {
        $response = $this->api('register', ['full_name' => 'A', 'phone' => '+965 5123 4567', 'phone_code' => '971', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass'], ['Accept-Language' => 'ar'])
            ->assertStatus(422);

        $this->assertStringContainsString('رقم جوال صحيحًا', (string) $response->json('message'));
    }
}
