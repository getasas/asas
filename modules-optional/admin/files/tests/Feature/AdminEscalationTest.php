<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Nobody acts on a super admin except a super admin, nobody acts on their own account or role through the
 * admin screens, nobody grants more than they hold, and admin routes refuse accounts that are not admins.
 */
class AdminEscalationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $supervisor;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();

        $this->admin      = User::where('email', 'admin@info.com')->firstOrFail();
        $this->supervisor = User::where('email', 'supervisor@info.com')->firstOrFail();
        $this->client     = User::where('email', 'client@info.com')->firstOrFail();
    }

    public function test_a_client_token_is_refused_on_admin_routes_even_the_exempt_profile(): void
    {
        $this->as($this->client)->getJson('/api/v1/admin/profile')->assertForbidden();
        $this->as($this->client)->putJson('/api/v1/admin/profile', ['full_name' => 'x'])->assertForbidden();
    }

    public function test_a_client_holding_an_admin_permission_is_still_refused(): void
    {
        $this->client->permissions()->attach($this->permission('admin.users.index'));

        $this->as($this->client)->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_a_supervisor_cannot_block_the_super_admin_or_itself(): void
    {
        $this->grant('admin.users.toggle');

        $this->as($this->supervisor)->postJson("/api/v1/admin/users/{$this->admin->id}/toggle-active")->assertForbidden();
        $this->as($this->supervisor)->postJson("/api/v1/admin/users/{$this->supervisor->id}/toggle-active")->assertForbidden();
        $this->assertTrue($this->admin->fresh()->is_active);
        $this->assertTrue($this->supervisor->fresh()->is_active);

        $this->as($this->supervisor)->postJson("/api/v1/admin/users/{$this->client->id}/toggle-active")->assertOk();
        $this->assertFalse($this->client->fresh()->is_active);
    }

    public function test_the_super_admin_cannot_block_itself_but_can_block_a_supervisor(): void
    {
        $this->as($this->admin)->postJson("/api/v1/admin/users/{$this->admin->id}/toggle-active")->assertForbidden();
        $this->as($this->admin)->postJson("/api/v1/admin/users/{$this->supervisor->id}/toggle-active")->assertOk();
    }

    public function test_a_supervisor_cannot_change_its_own_account_or_role_through_the_supervisors_screen(): void
    {
        $this->grant('admin.supervisors.update', 'admin.supervisors.destroy');
        $other = $this->roleWith('admin.supervisors.update');

        $this->as($this->supervisor)->putJson("/api/v1/admin/supervisors/{$this->supervisor->id}", ['role_id' => $other->id])->assertForbidden();
        $this->as($this->supervisor)->deleteJson("/api/v1/admin/supervisors/{$this->supervisor->id}")->assertForbidden();
        $this->assertSame($this->supervisor->role_id, $this->supervisor->fresh()->role_id);
    }

    public function test_a_supervisor_cannot_edit_or_delete_the_role_it_holds(): void
    {
        $this->grant('admin.roles.update', 'admin.roles.destroy');
        $role = $this->supervisor->role;

        $this->as($this->supervisor)->putJson("/api/v1/admin/roles/{$role->id}", ['permissions' => [$this->permission('admin.users.index')]])->assertForbidden();
        $this->as($this->supervisor)->deleteJson("/api/v1/admin/roles/{$role->id}")->assertForbidden();
        $this->assertFalse($role->permissions()->where('route_name', 'admin.users.index')->exists());
    }

    public function test_a_supervisor_cannot_grant_a_permission_it_does_not_hold(): void
    {
        $this->grant('admin.roles.store', 'admin.users.index');

        $this->as($this->supervisor)->postJson('/api/v1/admin/roles', $this->roleBody('wide', ['admin.roles.destroy']))->assertForbidden();
        $this->assertFalse(Role::where('slug', 'wide')->exists());

        $this->as($this->supervisor)->postJson('/api/v1/admin/roles', $this->roleBody('narrow', ['admin.users.index']))->assertCreated();
    }

    public function test_a_supervisor_cannot_edit_a_role_above_its_own(): void
    {
        $this->grant('admin.roles.update');
        $above = $this->roleWith('admin.roles.destroy');

        $this->as($this->supervisor)->putJson("/api/v1/admin/roles/{$above->id}", ['is_active' => false])->assertForbidden();
    }

    public function test_a_supervisor_cannot_assign_a_role_richer_than_its_own(): void
    {
        $this->grant('admin.supervisors.store', 'admin.supervisors.update', 'admin.users.index');
        $rich   = $this->roleWith('admin.users.index', 'admin.roles.destroy');
        $narrow = $this->roleWith('admin.users.index');

        $this->as($this->supervisor)->postJson('/api/v1/admin/supervisors', $this->supervisorBody('rich@example.com', $rich))->assertForbidden();
        $this->assertFalse(User::where('email', 'rich@example.com')->exists());

        $this->as($this->supervisor)->postJson('/api/v1/admin/supervisors', $this->supervisorBody('narrow@example.com', $narrow))->assertCreated();
        $peer = User::where('email', 'narrow@example.com')->firstOrFail();

        $this->as($this->supervisor)->putJson("/api/v1/admin/supervisors/{$peer->id}", ['role_id' => $rich->id])->assertForbidden();
        $this->assertSame($narrow->id, $peer->fresh()->role_id);
    }

    public function test_a_supervisor_cannot_act_on_a_supervisor_above_it(): void
    {
        $this->grant('admin.supervisors.update', 'admin.users.toggle');
        $boss = User::query()->create([
            'full_name' => 'Boss', 'email' => 'boss@example.com', 'phone' => '500000099', 'password' => 'password123',
            'is_active' => true, 'user_type' => 'supervisor', 'role_id' => $this->roleWith('admin.roles.destroy')->id,
        ]);

        $this->as($this->supervisor)->putJson("/api/v1/admin/supervisors/{$boss->id}", ['full_name' => 'renamed'])->assertForbidden();
        $this->as($this->supervisor)->postJson("/api/v1/admin/users/{$boss->id}/toggle-active")->assertForbidden();
    }

    public function test_the_super_admin_can_assign_any_role(): void
    {
        $rich = $this->roleWith('admin.roles.destroy');

        $this->as($this->admin)->putJson("/api/v1/admin/supervisors/{$this->supervisor->id}", ['role_id' => $rich->id])->assertOk();
        $this->assertSame($rich->id, $this->supervisor->fresh()->role_id);
    }

    # ── Helpers ───────────────────────────────────────────────────────────────

    private function as(User $user): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $this->withToken(JWTAuth::fromUser($user));
    }

    private function permission(string $routeName): int
    {
        return (int) Permission::where('route_name', $routeName)->valueOrFail('id');
    }

    private function grant(string ...$routeNames): void
    {
        $this->supervisor->role->permissions()->syncWithoutDetaching(array_map($this->permission(...), $routeNames));
    }

    private function roleWith(string ...$routeNames): Role
    {
        $role = Role::create(['slug' => 'role-'.uniqid(), 'is_active' => true]);
        $role->permissions()->sync(array_map($this->permission(...), $routeNames));

        return $role;
    }

    private function roleBody(string $slug, array $routeNames): array
    {
        $body = ['slug' => $slug, 'permissions' => array_map($this->permission(...), $routeNames)];

        foreach (config('translatable.locales') as $locale) {
            $body[$locale] = ['name' => $slug];
        }

        return $body;
    }

    private function supervisorBody(string $email, Role $role): array
    {
        return ['full_name' => 'Peer', 'email' => $email, 'password' => 'password123', 'role_id' => $role->id];
    }
}
