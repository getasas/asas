<?php

declare(strict_types=1);

namespace Modules\Geo\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Geo answers in Arabic: its field names come from the module's lang/ar.json, the request's language from Accept-Language.
 */
final class GeoArabicTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_validation_error_names_the_field_in_arabic(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());

        # The first error is about `phone_code`; its name comes from CountryRequest::attributes() and geo's ar.json.
        $this->withToken($token)->postJson('/api/v1/admin/countries', [], ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'حقل رمز الاتصال الدولي مطلوب.');

        $this->withToken($token)->postJson('/api/v1/admin/countries', [], ['Accept-Language' => 'en'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'The Phone Code field is required.');
    }
}
