<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserType;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds default roles with hierarchical RBAC structure.
 *
 * Hierarchy: super_admin (root) → supervisor → client → guest
 * Each child role inherits permissions from its parent.
 *
 * @package Database\Seeders
 */
class RoleSeeder extends Seeder
{
    /**
     * Seed the application's default roles.
     *
     * @return void
     */
    public function run(): void
    {
        $roles = [
            [
                'is_active'    => true,
                'slug'         => UserType::SUPER_ADMIN->value,
                'parent_id'    => null,
                'level'        => 0,
                'translations' => [
                    ['name' => 'Super Admin', 'locale' => 'en'],
                    ['name' => 'المشرف العام', 'locale' => 'ar'],
                ],
            ],
            [
                'is_active'    => true,
                'slug'         => UserType::SUPERVISOR->value,
                'parent_slug'  => UserType::SUPER_ADMIN->value,
                'level'        => 1,
                'translations' => [
                    ['name' => 'Supervisor', 'locale' => 'en'],
                    ['name' => 'المشرف', 'locale' => 'ar'],
                ],
            ],
            [
                'is_active'    => true,
                'slug'         => UserType::CLIENT->value,
                'parent_id'    => null,
                'level'        => 0,
                'translations' => [
                    ['name' => 'Client', 'locale' => 'en'],
                    ['name' => 'العميل', 'locale' => 'ar'],
                ],
            ],
            [
                'is_active'    => true,
                'slug'         => UserType::GUEST->value,
                'parent_id'    => null,
                'level'        => 0,
                'translations' => [
                    ['name' => 'Guest', 'locale' => 'en'],
                    ['name' => 'زائر', 'locale' => 'ar'],
                ],
            ],
        ];

        # Safe to run again: a role is found by its slug and left as the admin has it.
        $existing = Role::query()->pluck('slug')->all();

        insertRoles(array_values(array_filter($roles, fn (array $role): bool => ! in_array($role['slug'], $existing, true))));
    }
}
