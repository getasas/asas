<?php

declare(strict_types=1);

namespace Modules\Settings\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** Settings answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class SettingsArabicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->seed();
    }

    private function token(): string
    {
        return JWTAuth::fromUser(User::where('email', 'client@info.com')->firstOrFail());
    }

    public function test_reading_preferences_answers_by_the_header(): void
    {
        $this->withToken($this->token())
            ->getJson('/api/v1/client/settings', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم جلب الإعدادات بنجاح');

        $this->withToken($this->token())
            ->getJson('/api/v1/client/settings', ['Accept-Language' => 'en-US'])
            ->assertOk()
            ->assertJsonPath('message', 'Settings retrieved successfully');
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        $this->withToken($this->token())
            ->putJson('/api/v1/client/settings', ['locale' => 'xx'], ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'قيمة اللغة المختارة غير صحيحة.');
    }
}
