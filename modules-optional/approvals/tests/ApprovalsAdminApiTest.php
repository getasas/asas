<?php

declare(strict_types=1);

namespace Modules\Approvals\Tests;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Approvals\Approvals;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Approvals\Testing\TestItem;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class ApprovalsAdminApiTest extends TestCase
{
    use RefreshDatabase;

    private TestItem $item;

    private ApprovalRequest $request;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();

        $this->item    = TestItem::make();
        $this->request = app(Approvals::class)->submit($this->item, ['name' => 'New name', 'price' => 150]);
    }

    private function api(string $method, string $path, ?User $as, array $data = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, "/api/v1/admin/approvals{$path}", $data);
    }

    private function superAdmin(): User
    {
        return User::where('email', 'admin@info.com')->firstOrFail();
    }

    /** @param  list<string>  $routeNames */
    private function staff(array $routeNames): User
    {
        $role = Role::query()->create(['slug' => 'reviewer-'.uniqid(), 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->whereIn('route_name', $routeNames)->pluck('id'));

        return User::query()->create([
            'full_name' => 'Reviewer', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'supervisor', 'is_active' => true, 'role_id' => $role->id,
        ]);
    }

    public function test_every_route_is_named_and_under_rbac_auto(): void
    {
        foreach (['index', 'show', 'approve', 'reject'] as $action) {
            $route = app('router')->getRoutes()->getByName("admin.approvals.{$action}");

            $this->assertNotNull($route);
            $this->assertContains('rbac.auto', $route->gatherMiddleware());
            $this->assertSame(1, Permission::query()->where('route_name', "admin.approvals.{$action}")->count(), 'permission seeded');
        }
    }

    public function test_the_list_shows_pending_by_default_and_filters(): void
    {
        $other = TestItem::make('Other', 5);
        $done  = app(Approvals::class)->submit($other, ['name' => 'X']);
        app(Approvals::class)->reject($done, 'no');

        $pending = $this->api('GET', '', $this->superAdmin())->assertOk()->json('data.items');
        $this->assertSame([$this->request->id], array_column($pending, 'id'));

        $all = $this->api('GET', '?status=all', $this->superAdmin())->json('data.items');
        $this->assertCount(2, $all);

        $rejected = $this->api('GET', '?status=rejected&type=approval_test_item', $this->superAdmin())->json('data.items');
        $this->assertSame([$done->id], array_column($rejected, 'id'));

        $this->api('GET', '?status=nonsense', $this->superAdmin())->assertStatus(422);
    }

    public function test_show_compares_the_proposed_values_with_the_live_ones(): void
    {
        $changes = $this->api('GET', "/{$this->request->id}", $this->superAdmin())->assertOk()->json('data.changes');

        $this->assertSame(['field' => 'name', 'proposed' => 'New name', 'original' => 'Old name', 'live' => 'Old name', 'stale' => false], $changes[0]);
        $this->assertSame('price', $changes[1]['field']);

        $this->item->forceFill(['name' => 'Changed meanwhile'])->save();
        $changes = $this->api('GET', "/{$this->request->id}", $this->superAdmin())->json('data.changes');

        $this->assertSame(['Changed meanwhile', true], [$changes[0]['live'], $changes[0]['stale']]);
    }

    public function test_approve_writes_the_live_record_and_records_who_decided(): void
    {
        $admin = $this->superAdmin();

        $this->api('POST', "/{$this->request->id}/approve", $admin)->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertSame('New name', $this->item->fresh()->name);
        $this->assertSame([$admin->id, 'user'], [$this->request->fresh()->decided_by_id, $this->request->fresh()->decided_by_type]);
        $this->api('POST', "/{$this->request->id}/approve", $admin)->assertStatus(409);
    }

    public function test_reject_needs_a_reason_and_keeps_the_live_record(): void
    {
        $admin = $this->superAdmin();

        $this->api('POST', "/{$this->request->id}/reject", $admin)->assertStatus(422);
        $this->api('POST', "/{$this->request->id}/reject", $admin, ['reason' => 'Name breaks the rules', 'rejected_fields' => ['name']])
            ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejected_fields', ['name']);

        $this->assertSame('Old name', $this->item->fresh()->name);
        $this->api('POST', "/{$this->request->id}/reject", $admin, ['reason' => 'x'])->assertStatus(409);

        $second = app(Approvals::class)->submit(TestItem::make('Two', 1), ['name' => 'Y']);
        $this->api('POST', "/{$second->id}/reject", $admin, ['reason' => 'x', 'rejected_fields' => ['price']])->assertStatus(422);
    }

    public function test_approving_a_stale_request_is_refused_with_the_fields(): void
    {
        $this->item->forceFill(['name' => 'Changed meanwhile'])->save();

        $this->api('POST', "/{$this->request->id}/approve", $this->superAdmin())
            ->assertStatus(409);
        $this->assertTrue($this->api('GET', "/{$this->request->id}", $this->superAdmin())->json('data.changes.0.stale'), 'show names the stale field');
        $this->assertSame('Changed meanwhile', $this->item->fresh()->name);
    }

    public function test_only_staff_with_the_permission_may_use_each_route(): void
    {
        $reader = $this->staff(['admin.approvals.index', 'admin.approvals.show']);

        $this->api('GET', '', $reader)->assertOk();
        $this->api('GET', "/{$this->request->id}", $reader)->assertOk();
        $this->api('POST', "/{$this->request->id}/approve", $reader)->assertStatus(403);
        $this->api('POST', "/{$this->request->id}/reject", $reader, ['reason' => 'x'])->assertStatus(403);

        $client = User::where('email', 'client@info.com')->firstOrFail();
        $this->api('GET', '', $client)->assertStatus(403);
        $this->api('GET', '', null)->assertStatus(401);
    }

    public function test_with_no_holder_of_the_permission_the_super_admins_hear_so_someone_always_does(): void
    {
        if (! class_exists(GeneralNotification::class)) {
            $this->markTestSkipped('notifications module not installed');
        }

        $super = $this->superAdmin();
        $other = $this->staff(['admin.approvals.show']); // staff without the permission to list

        app(Approvals::class)->submit(TestItem::make('First', 1), ['name' => 'Again']);

        $this->assertSame(2, $super->notifications()->count()); // setUp submitted one request (nobody held the permission yet), this is the second: one message each
        $this->assertSame(0, $other->notifications()->count());
    }

    public function test_holders_of_the_permission_get_an_inbox_notification_super_admins_do_not_by_default(): void
    {
        if (! class_exists(GeneralNotification::class)) {
            $this->markTestSkipped('notifications module not installed');
        }

        $holder  = $this->staff(['admin.approvals.index']);
        $nobody  = $this->staff(['admin.approvals.show']);
        $super   = $this->superAdmin();
        $second  = TestItem::make('Second', 1);

        app(Approvals::class)->submit($second, ['name' => 'Again']);

        $this->assertSame(1, $holder->notifications()->count());
        $this->assertSame('approval_submitted', $holder->notifications()->first()->data['payload']['scenario']);
        $this->assertSame(0, $nobody->notifications()->count());
        $this->assertSame(1, $super->notifications()->count()); // only the one from setUp (no holder then); not for this request, which has a holder

        config(['approvals.notify_super_admins' => true]);
        app(Approvals::class)->submit(TestItem::make('Third', 2), ['name' => 'Again']);

        $this->assertSame(2, $super->notifications()->count());
        $this->assertSame(2, $holder->notifications()->count());
    }
}
