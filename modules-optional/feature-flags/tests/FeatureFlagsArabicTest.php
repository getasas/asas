<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\FeatureFlags\Models\FeatureFlag;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** Feature flags answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class FeatureFlagsArabicTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggling_a_flag_answers_in_arabic(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $flag  = FeatureFlag::create(['key' => 'arabic_flag', 'is_enabled' => false]);

        $this->withToken($token)
            ->postJson("/api/v1/admin/feature-flags/{$flag->id}/toggle", [], ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم تغيير حالة الميزة بنجاح');
    }
}
