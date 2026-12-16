<?php

# Helpers of the identity module. Loaded by app/Helpers/_load.php, so they arrive and leave with the module.

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

if (! function_exists('getUserType')) {
    function getUserType($request): array
    {
        return match ($request->user_type) {
            'admin'  => [UserType::SUPER_ADMIN->value, UserType::SUPER_ADMIN->value],
            'client' => [UserType::CLIENT->value],
            default  => [],
        };
    }
}

if (! function_exists('detectLoginField')) {
    function detectLoginField($login): ?string
    {
        $login = trim((string) $login);

        # Handle null / empty input explicitly
        if ($login === '') {
            return null;
        }

        # Valid email
        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            return 'email';
        }

        # Normalize phone by removing non-digits
        $digits = preg_replace('/[^\d]/', '', $login);

        # Consider as phone if reasonable length for local/international numbers
        if (strlen($digits) >= 7 && strlen($digits) <= 15) {
            return 'phone';
        }

        # Fallback: if contains any digit -> phone, otherwise -> email
        return preg_match('/\d/', $login) ? 'phone' : 'email';
    }
}

if (! function_exists('generateVerificationToken')) {
    function generateVerificationToken($type): string
    {
        return Str::uuid();
    }
}

if (! function_exists('insertRoles')) {
    function insertRoles($roles): void
    {
        DB::beginTransaction();
        try {
            foreach ($roles as $role) {
                # A parent is named by slug, never by a hard-coded id (ids differ after a rollback on MySQL).
                $parentId = $role['parent_id'] ?? (isset($role['parent_slug']) ? DB::table('roles')->where('slug', $role['parent_slug'])->value('id') : null);

                $roleId = DB::table('roles')->insertGetId([
                    'parent_id'  => $parentId,
                    'level'      => $role['level'] ?? 0,
                    'is_active'  => $role['is_active'],
                    'slug'       => $role['slug'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($role['translations'] as $translation) {
                    DB::table('role_translations')->insert([
                        'role_id' => $roleId,
                        'name'    => $translation['name'],
                        'locale'  => $translation['locale'],
                    ]);
                }
            }

            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Failed to insert roles',
                'error'   => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}

if (! function_exists('user_basic_data')) {
    function user_basic_data($user_id): array
    {
        $user = User::query()->find($user_id);

        return [
            'name'  => $user ? $user->full_name : __('Unknown User'),
            'email' => $user?->email,
        ];
    }
}
