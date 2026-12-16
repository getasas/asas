<?php

namespace Tests\Feature;

use App\DTO\Notifications\NotificationContext;
use App\Enums\NotificationScenario;
use App\Models\User;
use App\Services\Utilities\Notifications\NotifyOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Notifications answer in Arabic: its lines come from lang/modules/notifications/ar.json (loaded by
 * CoreServiceProvider) and the request's language from Accept-Language. A notification sent outside a
 * request is written in the language its recipient chose (users.locale).
 */
class NotificationsArabicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->seed();
    }

    public function test_mark_all_read_answers_by_the_header(): void
    {
        $token = JWTAuth::fromUser(User::where('email', 'client@info.com')->firstOrFail());

        $this->withToken($token)
            ->postJson('/api/v1/notifications/mark-all-read', [], ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم تحديد جميع الإشعارات كمقروءة');

        $this->withToken($token)
            ->postJson('/api/v1/notifications/mark-all-read', [], ['Accept-Language' => 'en-US'])
            ->assertOk()
            ->assertJsonPath('message', 'All notifications marked as read');
    }

    public function test_a_scenario_is_written_in_each_recipient_language(): void
    {
        $admins = User::query()->whereIn('user_type', ['super_admin', 'supervisor'])->where('is_active', true)->get();
        $this->assertGreaterThan(0, $admins->count());

        $arabic = $admins->first();
        $arabic->forceFill(['locale' => 'ar'])->save();
        $others = $admins->slice(1);
        $others->each(fn (User $admin) => $admin->forceFill(['locale' => 'en'])->save());

        # The request that raised the scenario was in English; the Arabic reader still gets Arabic.
        app()->setLocale('en');
        app(NotifyOrchestrator::class)->notify(
            NotificationScenario::USER_REGISTERED->value,
            NotificationContext::fromModel(null, User::where('email', 'client@info.com')->firstOrFail()),
        );

        $this->assertSame('تم تسجيل مستخدم جديد', $this->lastMessageOf($arabic));
        foreach ($others as $admin) {
            $this->assertSame('A new user has registered', $this->lastMessageOf($admin));
        }
    }

    private function lastMessageOf(User $user): ?string
    {
        $data = DB::table('notifications')
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->where('data', 'like', '%user_registered%')
            ->latest()
            ->value('data');

        return json_decode((string) $data, true)['message'] ?? null;
    }
}
