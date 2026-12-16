<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Identity answers in Arabic: its lines come from lang/modules/identity/ar.json (loaded by CoreServiceProvider),
 * the request's language from Accept-Language, and the user's saved locale only for what is sent outside a request.
 */
class IdentityArabicTest extends TestCase
{
    use RefreshDatabase;

    private function failedLogin(array $headers): string
    {
        return (string) $this->postJson('/api/v1/client/auth/login', ['login' => 'nobody@example.com', 'password' => 'wrong-password-1'], $headers)
            ->assertStatus(422)
            ->json('message');
    }

    public function test_the_same_endpoint_answers_by_the_header(): void
    {
        $arabic  = 'بيانات الدخول غير صحيحة، يرجى المحاولة مرة أخرى.';
        $english = 'Invalid email or password, please try again!';

        $this->assertSame($arabic, $this->failedLogin(['Accept-Language' => 'ar']));
        $this->assertSame($english, $this->failedLogin(['Accept-Language' => 'en-US']));
        $this->assertSame($english, $this->failedLogin([]));

        config(['app.locale' => 'ar']);

        $this->assertSame($arabic, $this->failedLogin(['Accept-Language' => '']));
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        # The first error is about `login`; its name comes from the request's attributes() and identity's ar.json.
        $this->postJson('/api/v1/client/auth/login', [], ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'حقل البريد الإلكتروني أو رقم الجوال مطلوب.');
    }

    public function test_the_saved_locale_is_the_language_outside_a_request(): void
    {
        config(['app.locale' => 'ar']);

        $this->assertSame('en', User::factory()->make(['locale' => 'en'])->preferredLocale());
        $this->assertSame('ar', User::factory()->make(['locale' => null])->preferredLocale());
        $this->assertSame('ar', User::factory()->make(['locale' => 'xx'])->preferredLocale());
    }
}
