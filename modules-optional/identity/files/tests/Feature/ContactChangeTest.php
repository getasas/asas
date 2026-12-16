<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ContactChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Modules\Verification\Channels\SmsChannel;
use Modules\Verification\Notifications\SendEmailVerification;
use Modules\Verification\Notifications\SendPhoneVerification;
use Tests\TestCase;

/**
 * An email or phone changes only with a code sent to the NEW address; the value is stored in its one form; the
 * change ends older tokens and tells the old address.
 */
class ContactChangeTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = '111111';

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        Notification::fake();
        config(['verification.fixed_code' => self::CODE, 'identity.login_field' => 'both']);
    }

    private function account(string $email = 'owner@example.test', string $phone = '966500000051'): User
    {
        return User::factory()->create(['email' => $email, 'phone' => $phone, 'phone_code' => '966', 'password' => 'secret-pass-1']);
    }

    private function tokenFor(User $user): string
    {
        return auth('api')->login($user);
    }

    /** Each call starts like a new HTTP request: fresh guards and a JWT reader that holds no earlier token. */
    private function send(string $method, string $uri, string $token, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');

        return $this->json($method, $uri, $data, ['Authorization' => 'Bearer '.$token]);
    }

    public function test_profile_update_cannot_change_the_email_or_phone_without_a_code(): void
    {
        $user  = $this->account();
        $token = $this->tokenFor($user);

        $this->send('PUT', '/api/v1/client/profile', $token, ['email' => 'thief@example.test'])->assertStatus(422);
        $this->send('PUT', '/api/v1/client/profile', $token, ['phone' => '966511111111'])->assertStatus(422);

        $this->assertSame('owner@example.test', $user->fresh()->email);
        $this->assertSame('966500000051', $user->fresh()->phone);
    }

    public function test_an_email_changes_only_after_the_code_sent_to_the_new_address(): void
    {
        $user  = $this->account();
        $token = $this->tokenFor($user);

        $ask = $this->send('POST', '/api/v1/client/profile/contact', $token, ['type' => 'email', 'value' => '  New@Example.TEST '])
            ->assertOk()->assertJsonPath('data.target', 'new@example.test');

        Notification::assertSentOnDemand(SendEmailVerification::class, fn ($n, $channels, AnonymousNotifiable $to) => $to->routeNotificationFor('mail') === 'new@example.test');
        $this->assertSame('owner@example.test', $user->fresh()->email, 'nothing changes before the code');

        $this->send('POST', '/api/v1/client/profile/contact/confirm', $token, ['token' => $ask->json('data.token'), 'code' => '000000'])->assertStatus(422);
        $this->assertSame('owner@example.test', $user->fresh()->email);

        $fresh = $this->send('POST', '/api/v1/client/profile/contact/confirm', $token, ['token' => $ask->json('data.token'), 'code' => self::CODE])
            ->assertOk()->json('data.token');

        $this->assertSame('new@example.test', $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->send('GET', '/api/v1/client/profile', $token)->assertStatus(401);
        $this->send('GET', '/api/v1/client/profile', $fresh)->assertOk();

        Notification::assertSentOnDemand(ContactChangedNotification::class, fn ($n, $channels, AnonymousNotifiable $to) => $to->routeNotificationFor('mail') === 'owner@example.test');
    }

    public function test_a_phone_change_stores_the_one_saudi_form_and_texts_the_old_number(): void
    {
        $user  = $this->account();
        $token = $this->tokenFor($user);

        $ask = $this->send('POST', '/api/v1/client/profile/contact', $token, ['type' => 'phone', 'value' => '0512345678'])
            ->assertOk()->assertJsonPath('data.target', '966512345678');

        Notification::assertSentOnDemand(SendPhoneVerification::class);

        $this->send('POST', '/api/v1/client/profile/contact/confirm', $token, ['token' => $ask->json('data.token'), 'code' => self::CODE])->assertOk();

        $this->assertSame('966512345678', $user->fresh()->phone);
        $this->assertSame('966', $user->fresh()->phone_code);
        Notification::assertSentOnDemand(ContactChangedNotification::class, fn ($n, $channels, AnonymousNotifiable $to) => ($to->routeNotificationFor(SmsChannel::class)['number'] ?? null) === '966500000051');
    }

    public function test_an_address_of_another_account_is_refused_in_any_form(): void
    {
        $this->account('other@example.test', '966500000052');
        $token = $this->tokenFor($this->account());

        $this->send('POST', '/api/v1/client/profile/contact', $token, ['type' => 'email', 'value' => 'OTHER@example.test'])->assertStatus(422);
        $this->send('POST', '/api/v1/client/profile/contact', $token, ['type' => 'phone', 'value' => '+966 500000052'])->assertStatus(422);
        $this->send('POST', '/api/v1/client/profile/contact', $token, ['type' => 'phone', 'value' => '01012345678'])->assertStatus(422);
        $this->send('POST', '/api/v1/client/profile/contact', $token, ['type' => 'email', 'value' => 'owner@example.test'])->assertStatus(422);
    }

    public function test_a_code_is_good_only_for_the_account_that_asked(): void
    {
        $owner    = $this->account();
        $stranger = $this->account('stranger@example.test', '966500000053');

        $ask = $this->send('POST', '/api/v1/client/profile/contact', $this->tokenFor($owner), ['type' => 'email', 'value' => 'new@example.test'])->assertOk();

        $this->send('POST', '/api/v1/client/profile/contact/confirm', $this->tokenFor($stranger), ['token' => $ask->json('data.token'), 'code' => self::CODE])
            ->assertStatus(422);

        $this->assertSame('stranger@example.test', $stranger->fresh()->email);
    }

    public function test_an_address_taken_while_the_code_was_pending_is_refused(): void
    {
        $user  = $this->account();
        $token = $this->tokenFor($user);

        $ask = $this->send('POST', '/api/v1/client/profile/contact', $token, ['type' => 'email', 'value' => 'new@example.test'])->assertOk();
        $this->account('new@example.test', '966500000054');

        $this->send('POST', '/api/v1/client/profile/contact/confirm', $token, ['token' => $ask->json('data.token'), 'code' => self::CODE])->assertStatus(422);
        $this->assertSame('owner@example.test', $user->fresh()->email);
    }
}
