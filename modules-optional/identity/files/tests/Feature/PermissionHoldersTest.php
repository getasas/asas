<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Auth\PermissionHolders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

final class PermissionHoldersTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function user(array $attributes = []): User
    {
        $this->n++;

        return User::query()->create(array_merge([
            'full_name' => "Staff {$this->n}",
            'email'     => "staff{$this->n}@example.test",
            'phone'     => '55000000'.str_pad((string) $this->n, 2, '0', STR_PAD_LEFT),
            'password'  => 'secret-pass-1',
            'user_type' => 'supervisor',
            'is_active' => true,
        ], $attributes));
    }

    private function permission(string $routeName): Permission
    {
        return Permission::query()->create(['route_name' => $routeName, 'name' => $routeName, 'resource' => 'x', 'action' => 'y']);
    }

    private function role(bool $active = true): Role
    {
        return Role::query()->create(['slug' => 'r'.$this->n++, 'is_active' => $active]);
    }

    public function test_holders_through_role_or_directly_and_nobody_else(): void
    {
        $permission = $this->permission('admin.approvals.index');
        $other      = $this->permission('admin.other.index');

        $role = $this->role();
        $role->permissions()->attach($permission);

        $viaRole  = $this->user(['role_id' => $role->id]);
        $direct   = $this->user();
        $direct->permissions()->attach($permission);
        $this->user();                                  // holds nothing
        $wrong = $this->user();
        $wrong->permissions()->attach($other);

        $ids = PermissionHolders::for('admin.approvals.index')->pluck('id')->sort()->values()->all();

        $this->assertSame([$viaRole->id, $direct->id], $ids);
    }

    public function test_inactive_banned_deleted_users_and_inactive_roles_are_left_out(): void
    {
        $permission = $this->permission('admin.approvals.index');
        $active     = $this->role();
        $inactive   = $this->role(false);
        $active->permissions()->attach($permission);
        $inactive->permissions()->attach($permission);

        $ok = $this->user(['role_id' => $active->id]);
        $this->user(['role_id' => $inactive->id]);
        $this->user(['role_id' => $active->id, 'is_active' => false]);
        $this->user(['role_id' => $active->id, 'is_ban' => true]);
        $this->user(['role_id' => $active->id])->delete();

        $this->assertSame([$ok->id], PermissionHolders::for('admin.approvals.index')->pluck('id')->all());
    }

    public function test_super_admins_only_when_asked(): void
    {
        $this->permission('admin.approvals.index');
        $super = $this->user(['user_type' => 'super_admin']);

        $this->assertTrue(PermissionHolders::for('admin.approvals.index')->isEmpty());
        $this->assertSame([$super->id], PermissionHolders::for('admin.approvals.index', true)->pluck('id')->all());
    }

    public function test_an_unknown_permission_name_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PermissionHolders::for('admin.no-such.route');
    }
}
