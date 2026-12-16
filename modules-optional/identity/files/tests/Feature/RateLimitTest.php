<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rate-limit.login_per_minute' => 2, 'rate-limit.auth_per_minute' => 3]);
    }

    private function login(string $login, string $url = '/api/v1/client/auth/login')
    {
        return $this->postJson($url, ['login' => $login, 'password' => 'wrong-pass']);
    }

    public function test_login_is_limited_per_account_in_the_envelope(): void
    {
        $this->login('a@example.test')->assertStatus(422);
        $this->login('A@example.test')->assertStatus(422);

        $this->login('a@example.test')->assertStatus(429)->assertJsonPath('status', 'fail');
        $this->login('b@example.test')->assertStatus(422);
    }

    public function test_phone_formats_of_one_account_share_one_login_bucket(): void
    {
        config(['identity.login_field' => 'both', 'rate-limit.login_per_minute' => 5]);

        $formats = ['+966 50 123 4567', '966-50-123-4567', '966501234567'];

        foreach (range(0, 4) as $attempt) {
            $this->login($formats[$attempt % 3])->assertStatus(422);
        }

        $this->login($formats[2])->assertStatus(429);
    }

    public function test_admin_login_is_limited_too(): void
    {
        $this->requiresAdmin();

        $url = '/api/v1/admin/auth/login';

        $this->login('a@example.test', $url)->assertStatus(422);
        $this->login('a@example.test', $url)->assertStatus(422);
        $this->login('a@example.test', $url)->assertStatus(429);
    }

    public function test_other_auth_routes_are_limited_per_ip(): void
    {
        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/v1/client/auth/reset-password', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/client/auth/reset-password', [])->assertStatus(429);
    }

    public function test_zero_turns_the_limit_off(): void
    {
        config(['rate-limit.login_per_minute' => 0]);

        foreach (range(1, 4) as $attempt) {
            $this->login('a@example.test')->assertStatus(422);
        }
    }
}
