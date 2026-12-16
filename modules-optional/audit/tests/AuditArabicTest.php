<?php

declare(strict_types=1);

namespace Modules\Audit\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** Audit answers in Arabic when the request asks for it: its line comes from the module's lang/ar.json. */
final class AuditArabicTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_listing_answers_in_arabic(): void
    {
        $this->requiresIdentity();
        $this->seed();

        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());

        $this->withToken($token)->getJson('/api/v1/admin/audit-logs', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم جلب سجل العمليات بنجاح');
    }
}
