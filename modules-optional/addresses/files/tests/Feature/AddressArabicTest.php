<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Addresses answer in Arabic: its lines come from lang/modules/addresses/ar.json (loaded by CoreServiceProvider)
 * and the request's language from Accept-Language.
 */
class AddressArabicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->seed();
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');
        $this->withToken(JWTAuth::fromUser(User::where('email', 'client@info.com')->firstOrFail()));
    }

    public function test_listing_addresses_answers_by_the_header(): void
    {
        $this->getJson('/api/v1/client/addresses', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم جلب العناوين بنجاح');

        $this->getJson('/api/v1/client/addresses', ['Accept-Language' => 'en-US'])
            ->assertOk()
            ->assertJsonPath('message', 'Addresses retrieved');
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        # The first error is about `name`; its name comes from the request's attributes() and this module's ar.json.
        $this->postJson('/api/v1/client/addresses', ['address' => 'x'], ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'حقل الاسم مطلوب.');
    }
}
