<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** Shipping names its fields in Arabic: the names come from the module's lang/ar.json, the language from Accept-Language. */
final class ShippingArabicTest extends TestCase
{
    use RefreshDatabase;

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $saudi = Country::where('short_name', 'SA')->firstOrFail();

        # Only delivery_eta_min_days is missing, so the message is its error alone.
        $zone = [
            'country_id' => $saudi->id, 'shipping_cost' => 10, 'delivery_eta_max_days' => 2,
            'en'         => ['name' => 'Coast Zone'], 'ar' => ['name' => 'منطقة الساحل'],
        ];

        $this->withToken($token)
            ->postJson('/api/v1/admin/shipping-zones', $zone, ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'حقل الحد الأدنى لأيام التوصيل مطلوب.');
    }
}
