<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Auth\SignInPolicy;
use Tests\TestCase;

final class SignInPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresIdentity();
    }

    public function test_unknown_value_gives_email(): void
    {
        config(['identity.login_field' => 'sms']);

        $this->assertSame('email', SignInPolicy::mode());
    }

    public function test_email_mode_fields(): void
    {
        config(['identity.login_field' => 'email']);

        $this->assertSame(['email'], SignInPolicy::acceptedFields());
        $this->assertSame(['email'], SignInPolicy::registerFields());
    }

    public function test_phone_mode_fields(): void
    {
        config(['identity.login_field' => 'phone']);

        $this->assertSame(['phone'], SignInPolicy::acceptedFields());
        $this->assertSame(['phone'], SignInPolicy::registerFields());
    }

    public function test_both_mode_fields(): void
    {
        config(['identity.login_field' => 'both']);

        $this->assertSame(['email', 'phone'], SignInPolicy::acceptedFields());
        $this->assertSame(['email', 'phone'], SignInPolicy::registerFields());
    }

    public function test_field_is_null_for_a_value_the_mode_refuses(): void
    {
        config(['identity.login_field' => 'email']);
        $this->assertNull(SignInPolicy::field('0501234567'));
        $this->assertSame('email', SignInPolicy::field('a@b.co'));

        config(['identity.login_field' => 'phone']);
        $this->assertNull(SignInPolicy::field('a@b.co'));
        $this->assertSame('phone', SignInPolicy::field('0501234567'));
    }
}
