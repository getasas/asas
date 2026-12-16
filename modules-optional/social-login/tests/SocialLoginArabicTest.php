<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\SocialLogin\Testing\SocialLoginHelpers;
use Tests\TestCase;

/** Social sign-in answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class SocialLoginArabicTest extends TestCase
{
    use RefreshDatabase, SocialLoginHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSocial(['rate-limit.auth_per_minute' => 0]);
    }

    public function test_refusals_and_field_names_are_arabic(): void
    {
        $this->user();
        $this->withHeader('Accept-Language', 'ar');

        $this->signIn()->assertStatus(409)
            ->assertJsonPath('message', 'يوجد حساب بهذا البريد الإلكتروني. سجّل الدخول إليه ثم اربط حساب Google من ملفك الشخصي.');

        $this->api('POST', '/client/auth/social/google')->assertStatus(422)
            ->assertJsonPath('message', 'حقل رمز تسجيل الدخول مطلوب.');
    }

    public function test_a_linked_account_answers_in_arabic(): void
    {
        $user = $this->user();
        $this->withHeader('Accept-Language', 'ar');

        $this->link($user)->assertOk()->assertJsonPath('message', 'تم ربط حساب Google بحسابك.');
    }
}
