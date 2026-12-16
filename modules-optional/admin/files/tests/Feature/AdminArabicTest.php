<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Admin answers in Arabic: its lines come from lang/modules/admin/ar.json (loaded by CoreServiceProvider)
 * and the request's language from Accept-Language.
 */
class AdminArabicTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();

        $this->admin  = User::where('email', 'admin@info.com')->firstOrFail();
        $this->client = User::where('email', 'client@info.com')->firstOrFail();
    }

    private function toggle(array $headers): string
    {
        return (string) $this->withToken(JWTAuth::fromUser($this->admin))
            ->postJson("/api/v1/admin/users/{$this->client->id}/toggle-active", [], $headers)
            ->assertOk()
            ->json('message');
    }

    public function test_toggling_a_user_answers_by_the_header(): void
    {
        $this->assertSame('تم حظر المستخدم بنجاح', $this->toggle(['Accept-Language' => 'ar']));
        $this->assertSame('تم تفعيل المستخدم بنجاح', $this->toggle(['Accept-Language' => 'ar']));
        $this->assertSame('User blocked successfully', $this->toggle(['Accept-Language' => 'en-US']));
        $this->assertSame('User activated successfully', $this->toggle([]));
    }

    public function test_a_client_token_is_refused_in_arabic(): void
    {
        $this->withToken(JWTAuth::fromUser($this->client))
            ->getJson('/api/v1/admin/profile', ['Accept-Language' => 'ar'])
            ->assertForbidden()
            ->assertJsonPath('message', 'تم رفض الوصول. يتطلب هذا الإجراء حساب إدارة.');
    }
}
