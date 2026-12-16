<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Tokens die when they should: short access tokens, refresh inside a window (expired tokens included), and every
 * token of a user revoked by a password change, a block or ban.
 */
class TokenRevocationTest extends TestCase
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

    private function account(): User
    {
        $user = new User;
        $user->forceFill([
            'full_name' => 'Owner', 'email' => 'owner@example.test', 'phone' => '966500000041', 'phone_code' => '966',
            'password'  => 'original-pass', 'user_type' => 'client', 'is_active' => true,
        ])->save();

        return $user;
    }

    private function login(string $password = 'original-pass'): string
    {
        return $this->send('POST', '/api/v1/client/auth/login', null, ['login' => 'owner@example.test', 'password' => $password])
            ->assertOk()->json('data.token');
    }

    /** Each call starts like a new HTTP request: fresh guards and a JWT reader that holds no earlier token. */
    private function send(string $method, string $uri, ?string $token = null, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $headers = $token ? ['Authorization' => 'Bearer '.$token] : [];

        return $this->json($method, $uri, $data, $headers);
    }

    private function profile(string $token)
    {
        return $this->send('GET', '/api/v1/client/profile', $token);
    }

    public function test_a_password_reset_ends_every_token(): void
    {
        $this->account();
        $token = $this->login();
        $this->profile($token)->assertOk();

        $reset = $this->send('POST', '/api/v1/client/auth/forgot-password', null, ['login' => 'owner@example.test'])->json('data.verification_token');
        $this->send('POST', '/api/v1/client/auth/verify', null, ['login' => 'owner@example.test', 'code' => self::CODE, 'token' => $reset])->assertOk();
        $this->send('POST', '/api/v1/client/auth/reset-password', null, ['token' => $reset, 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])->assertOk();

        $this->profile($token)->assertStatus(401);
        $this->profile($this->login('brand-new-pass'))->assertOk();
    }

    public function test_a_password_changed_anywhere_ends_every_token_and_is_dated(): void
    {
        $user  = $this->account();
        $token = $this->login();

        $user->update(['password' => 'changed-by-admin']);

        $this->profile($token)->assertStatus(401)->assertJsonPath('data.error_code', 'token_revoked');
        $this->assertNotNull($user->fresh()->last_password_change_at);
    }

    public function test_a_ban_or_block_ends_every_token(): void
    {
        $user  = $this->account();
        $token = $this->login();

        $user->update(['is_ban' => true]);

        $this->profile($token)->assertStatus(401);
        $this->send('POST', '/api/v1/client/auth/refresh', $token)->assertStatus(401);
    }

    public function test_a_new_user_type_ends_every_token(): void
    {
        $user  = User::factory()->create(['phone' => '966500000042']);
        $token = auth('api')->login($user);
        $this->profile($token)->assertOk();

        $user->update(['user_type' => 'supervisor']);

        $this->profile($token)->assertStatus(401);
    }

    public function test_other_profile_saves_keep_the_token(): void
    {
        $user  = $this->account();
        $token = $this->login();

        $user->update(['full_name' => 'Renamed', 'last_login_at' => now()]);

        $this->profile($token)->assertOk();
    }

    public function test_an_access_token_lives_an_hour_by_default(): void
    {
        $this->account();
        $token = $this->login();

        $this->travel(59)->minutes();
        $this->profile($token)->assertOk();

        $this->travel(2)->minutes();
        $this->profile($token)->assertStatus(401);
    }

    public function test_an_expired_token_is_refreshed_inside_the_window(): void
    {
        $this->account();
        $token = $this->login();

        $this->travel(3)->hours();
        $this->profile($token)->assertStatus(401);

        $fresh = $this->send('POST', '/api/v1/client/auth/refresh', $token)->assertOk()->json('data.token');

        $this->profile($fresh)->assertOk();

        # The old one still passes inside the 30-second grace (parallel requests), then it is used up.
        $this->travel(31)->seconds();
        $this->send('POST', '/api/v1/client/auth/refresh', $token)->assertStatus(401);
    }

    public function test_no_refresh_after_the_window(): void
    {
        $this->account();
        $token = $this->login();

        $this->travel(61)->days();

        $this->send('POST', '/api/v1/client/auth/refresh', $token)->assertStatus(401);
    }

    public function test_a_revoked_token_cannot_be_refreshed_back_to_life(): void
    {
        $user  = $this->account();
        $token = $this->login();

        $user->update(['password' => 'changed-elsewhere']);

        $this->send('POST', '/api/v1/client/auth/refresh', $token)->assertStatus(401);
    }

    public function test_a_refreshed_token_keeps_its_version_and_dies_with_the_next_change(): void
    {
        $user  = $this->account();
        $fresh = $this->send('POST', '/api/v1/client/auth/refresh', $this->login())->assertOk()->json('data.token');

        $this->profile($fresh)->assertOk();

        $user->update(['password' => 'changed-again']);
        $this->profile($fresh)->assertStatus(401);
    }

    public function test_refresh_and_logout_carry_the_active_check(): void
    {
        $this->assertContains('active', Route::getRoutes()->getByName('client.auth.refresh')->gatherMiddleware());
        $this->assertContains('active', Route::getRoutes()->getByName('client.auth.logout')->gatherMiddleware());
    }

    public function test_a_deactivated_account_cannot_refresh(): void
    {
        $user  = $this->account();
        $token = $this->login();

        # Deactivation without the observer (a raw update), so only the active check stands in the way.
        User::query()->whereKey($user->id)->update(['is_active' => false]);

        $this->send('POST', '/api/v1/client/auth/refresh', $token)->assertStatus(403);
    }
}
