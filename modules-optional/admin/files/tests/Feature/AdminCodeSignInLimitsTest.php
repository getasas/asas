<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\PinsBootEnv;
use Tests\TestCase;

/**
 * identity.admin-login=code: the attempt limits of the two code routes. Not seeded on purpose: the seeders read every
 * route's middleware, which fixes it before the limit is attached when a route is matched (a test-process effect only).
 */
class AdminCodeSignInLimitsTest extends TestCase
{
    use PinsBootEnv, RefreshDatabase;

    /** @var array<string, string> */
    protected array $bootEnv = ['IDENTITY_ADMIN_LOGIN' => 'code'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        Notification::fake();

        (new User)->forceFill([
            'full_name' => 'Admin', 'email' => 'boss@example.test', 'phone' => '966500000041', 'phone_code' => '966',
            'password'  => null, 'user_type' => 'super_admin', 'is_active' => true,
        ])->save();
    }

    private function api(string $uri, array $data)
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->flushHeaders();

        return $this->postJson('/api/v1/admin/auth/'.$uri, $data);
    }

    public function test_the_code_request_is_limited_per_ip_whether_or_not_the_admin_exists(): void
    {
        config(['rate-limit.auth_per_minute' => 2, 'verification.limits.per_target_10_minutes' => 0, 'verification.limits.per_target_day' => 0, 'verification.limits.per_ip_hour' => 0]);

        $this->api('login-code', ['login' => 'boss@example.test'])->assertOk();
        $this->api('login-code', ['login' => 'nobody@example.test'])->assertOk();
        $this->api('login-code', ['login' => 'nobody2@example.test'])->assertStatus(429);
    }

    public function test_wrong_guesses_are_limited_per_login_and_ip(): void
    {
        config(['rate-limit.login_per_minute' => 3]);

        foreach (range(1, 3) as $i) {
            $this->api('login-code/verify', ['login' => 'boss@example.test', 'code' => '000000', 'token' => 'made-up-token'])->assertStatus(422);
        }

        $this->api('login-code/verify', ['login' => 'boss@example.test', 'code' => '000000', 'token' => 'made-up-token'])->assertStatus(429);
    }
}
