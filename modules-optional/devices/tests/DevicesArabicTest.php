<?php

declare(strict_types=1);

namespace Modules\Devices\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Devices answers in Arabic: its line comes from the module's lang/ar.json, loaded by ModuleServiceProvider::boot()
 * (the first package module to use it), the language from Accept-Language.
 */
final class DevicesArabicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
    }

    public function test_registering_a_device_answers_in_arabic(): void
    {
        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'client@info.com')->firstOrFail());

        $this->withToken($token)
            ->postJson('/api/v1/client/notifications/device', ['device_id' => 'dev-1', 'device_token' => 'tok-1', 'device_type' => 'ios'], ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم تسجيل الجهاز بنجاح');
    }
}
