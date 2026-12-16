<?php

declare(strict_types=1);

namespace Modules\Audit\Tests;

use App\Contracts\Audit\AuditServiceInterface;
use App\Infrastructure\Audit\NullAuditService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Audit\Models\AuditLog;
use Modules\Audit\Services\AuditService;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class AuditTest extends TestCase
{
    use RefreshDatabase;

    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
    }

    public function test_module_binding_replaces_the_core_no_op(): void
    {
        $service = app(AuditServiceInterface::class);

        $this->assertInstanceOf(AuditService::class, $service);
        $this->assertNotInstanceOf(NullAuditService::class, $service);
    }

    public function test_admin_action_change_and_deletion_are_stored(): void
    {
        $this->seed();
        $service = app(AuditServiceInterface::class);

        $service->logAdminAction('user.banned', ['user_id' => 42]);
        $this->assertSame(42, AuditLog::where('action', 'admin_action')->firstOrFail()->new_values['user_id']);

        $user = User::where('email', 'client@info.com')->firstOrFail();
        $user->update(['full_name' => 'Renamed']);
        $service->logChange($user);
        $service->logDeletion($user);

        $this->assertSame(1, AuditLog::where('action', 'updated')->count());
        $this->assertSame(1, AuditLog::where('action', 'deleted')->count());
        $this->assertArrayNotHasKey('password', AuditLog::where('action', 'deleted')->firstOrFail()->old_values);
    }

    public function test_disabled_config_writes_nothing(): void
    {
        config(['audit.enabled' => false]);

        app(AuditServiceInterface::class)->logAdminAction('x');

        $this->assertSame(0, AuditLog::count());
    }

    public function test_admin_listing_filters_and_rejects_guests(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        app(AuditServiceInterface::class)->logAdminAction('a');

        $this->as()->getJson('/api/v1/admin/audit-logs')->assertUnauthorized();
        $this->as($token)->getJson('/api/v1/admin/audit-logs?action=admin_action')
            ->assertOk()
            ->assertJsonStructure(['status', 'message', 'data']);
    }

    public function test_prune_command_removes_old_entries(): void
    {
        app(AuditServiceInterface::class)->logAdminAction('old');
        AuditLog::query()->update(['created_at' => now()->subDays(200)]);
        app(AuditServiceInterface::class)->logAdminAction('fresh');

        $this->artisan('audit:prune')->assertSuccessful();

        $this->assertSame(1, AuditLog::count());
    }
}
