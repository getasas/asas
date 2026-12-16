<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** With the options at their defaults (signup=password, code-signin=off) there is no sign-in by code route. */
class CodeSignInDefaultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_there_is_no_login_code_route_by_default(): void
    {
        $this->requiresIdentity();

        $this->postJson('/api/v1/client/auth/login-code', ['login' => 'a@example.test'])->assertNotFound();
        $this->postJson('/api/v1/client/auth/login-code/verify', ['login' => 'a@example.test', 'code' => '111111', 'token' => 'x'])->assertNotFound();
    }
}
