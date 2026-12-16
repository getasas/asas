<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds a default user account for each role, with a known password. Only in the local and testing
 * environments: anywhere else it does nothing, and a production check fails if these accounts exist.
 *
 * @package Database\Seeders
 */
class UserSeeder extends Seeder
{
    public const FIXED_EMAILS = ['admin@info.com', 'supervisor@info.com', 'client@info.com', 'guest@info.com'];

    /**
     * Seed one user per role for development/testing.
     *
     * @return void
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $users = [
            [
                'full_name' => 'Super Admin',
                'email'     => 'admin@info.com',
                'phone'     => '966500000001',
                'user_type' => UserType::SUPER_ADMIN,
            ],
            [
                'full_name' => 'Supervisor',
                'email'     => 'supervisor@info.com',
                'phone'     => '966500000002',
                'user_type' => UserType::SUPERVISOR,
            ],
            [
                'full_name' => 'Client User',
                'email'     => 'client@info.com',
                'phone'     => '966500000003',
                'user_type' => UserType::CLIENT,
            ],
            [
                'full_name' => 'Guest User',
                'email'     => 'guest@info.com',
                'phone'     => '966500000004',
                'user_type' => UserType::GUEST,
            ],
        ];

        foreach ($users as $userData) {
            # Resolve the matching role by slug
            $role = Role::query()->where('slug', $userData['user_type']->value)->first();

            # Keyed by email, so running the seeder again changes nothing.
            User::query()->updateOrCreate(['email' => $userData['email']], [
                'full_name'         => $userData['full_name'],
                'phone_code'        => '966',
                'phone'             => $userData['phone'],
                'email'             => $userData['email'],
                'is_active'         => true,
                'is_ban'            => false,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'password'          => '12345678',
                'user_type'         => $userData['user_type']->value,
                'role_id'           => $role?->id,
                'gender'            => 'male',
                'remember_token'    => Str::random(10),
            ]);
        }
    }
}
