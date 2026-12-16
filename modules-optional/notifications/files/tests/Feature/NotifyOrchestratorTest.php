<?php

namespace Tests\Feature;

use App\DTO\Notifications\NotificationContext;
use App\Enums\NotificationScenario;
use App\Models\User;
use App\Services\Utilities\Notifications\NotifyOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotifyOrchestratorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
    }

    public function test_creating_a_user_notifies_admins(): void
    {
        $this->seed();

        $admins = User::query()->whereIn('user_type', ['super_admin', 'supervisor'])->count();
        $this->assertGreaterThan(0, $admins);

        $new = User::query()->create([
            'full_name' => 'New Person', 'phone_code' => '20', 'phone' => '1099999999',
            'email'     => 'new@info.com', 'password' => '12345678', 'user_type' => 'client',
            'is_active' => true, 'is_ban' => false, 'gender' => 'male',
        ]);

        $this->app->terminate();

        $this->assertGreaterThan(0, DB::table('notifications')->where('data', 'like', '%user_registered%')->count());
    }

    public function test_unknown_scenario_notifies_nobody(): void
    {
        $this->seed();
        $context = NotificationContext::fromModel(null, User::first());

        $this->assertSame(0, app(NotifyOrchestrator::class)->notify('nope', $context));
        $this->assertContains('user_registered', NotificationScenario::getValues());
    }
}
