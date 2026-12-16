<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Resend takes the `token` that register or forgot-password returned (the same field verify takes).
 */
class ResendCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        Notification::fake();
        config(['identity.login_field' => 'both']);
    }

    private function register(): string
    {
        return $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'New Person',
            'email'     => 'resend@example.test',
            'password'  => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
        ])->assertCreated()->json('data.verification_token');
    }

    public function test_resend_with_the_register_token_sends_the_code_again(): void
    {
        $token = $this->register();

        $this->postJson('/api/v1/client/auth/resend-code', ['token' => $token, 'login' => 'resend@example.test'])
            ->assertOk()
            ->assertJsonPath('data.verification_token', $token);
    }

    public function test_resend_without_a_login_works_too(): void
    {
        $token = $this->register();

        $this->postJson('/api/v1/client/auth/resend-code', ['token' => $token])->assertOk();
    }

    public function test_resend_refuses_a_login_the_code_did_not_go_to(): void
    {
        $token = $this->register();

        $this->postJson('/api/v1/client/auth/resend-code', ['token' => $token, 'login' => 'other@example.test'])
            ->assertStatus(422);
    }

    public function test_resend_needs_a_token(): void
    {
        $this->postJson('/api/v1/client/auth/resend-code', ['login' => 'resend@example.test'])->assertStatus(422);
    }
}
