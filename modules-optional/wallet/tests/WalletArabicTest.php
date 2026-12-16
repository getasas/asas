<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** Wallet answers in Arabic when the request asks for it: its lines come from the module's lang/ar.json. */
final class WalletArabicTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_adjustment_is_confirmed_in_arabic(): void
    {
        $this->requiresAdmin();

        $target = User::query()->create(['full_name' => 'Target', 'email' => 'target@example.test', 'is_active' => true, 'user_type' => 'client']);
        $admin  = User::query()->create(['full_name' => 'Admin', 'email' => 'super@example.test', 'is_active' => true, 'user_type' => 'super_admin']);

        $this->withToken(JWTAuth::fromUser($admin))
            ->postJson("/api/v1/admin/users/{$target->getKey()}/wallet/adjust", ['amount' => 500, 'direction' => 'credit', 'reason' => 'goodwill'], ['Idempotency-Key' => 'ar-adjust-0001', 'Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم تعديل رصيد المحفظة بنجاح.');
    }
}
