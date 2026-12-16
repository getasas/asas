<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\PinsBootEnv;
use Tests\TestCase;

/** identity.admin-login=both: the password route and the code routes exist side by side. */
class AdminBothSignInTest extends TestCase
{
    use PinsBootEnv, RefreshDatabase;

    /** @var array<string, string> */
    protected array $bootEnv = ['IDENTITY_ADMIN_LOGIN' => 'both'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();
        Notification::fake();
        config(['verification.fixed_code' => '111111', 'rate-limit.login_per_minute' => 0, 'rate-limit.auth_per_minute' => 0]);
    }

    private function api(string $uri, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->flushHeaders();

        return $this->postJson('/api/v1/admin/auth/'.$uri, $data);
    }

    public function test_the_password_and_the_code_both_sign_an_admin_in(): void
    {
        $this->api('login', ['login' => 'admin@info.com', 'password' => '12345678'])->assertOk();

        $token = $this->api('login-code', ['login' => 'admin@info.com'])->assertOk()->json('data.verification_token');
        $this->api('login-code/verify', ['login' => 'admin@info.com', 'code' => '111111', 'token' => $token])->assertOk();
    }

    public function test_the_supervisor_screen_still_asks_for_a_password(): void
    {
        $token = $this->api('login', ['login' => 'admin@info.com', 'password' => '12345678'])->json('data.token');
        $role  = \App\Models\Role::query()->firstOrFail();

        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->flushHeaders();

        # Passwords still work in `both`, so the supervisor screen still asks for one.
        $this->withToken($token)->postJson('/api/v1/admin/supervisors', [
            'full_name' => 'No Password', 'email' => 'nopass@example.test', 'role_id' => $role->id,
        ])->assertStatus(422);
    }
}
