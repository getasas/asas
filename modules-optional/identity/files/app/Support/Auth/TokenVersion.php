<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Which change ends every session of a user, and the check a token's `tv` claim must pass.
 */
final class TokenVersion
{
    /** True when the token's version is the user's current one. */
    public static function matches(Authenticatable $user, int $tokenVersion): bool
    {
        return $tokenVersion === (int) ($user->token_version ?? 0);
    }

    /**
     * Called while a user is saved: a new password, a block or ban, a new email or phone, or a new role or user
     * type ends every token issued before (and a new password is dated). The caller's own token ends too: it
     * signs in again. Permissions are read live, so a change to a role's permissions needs no revocation.
     */
    public static function bumpIfNeeded(User $user): void
    {
        if (! $user->exists) {
            return;
        }

        $blocked = ($user->isDirty('is_active') && ! $user->is_active) || ($user->isDirty('is_ban') && $user->is_ban);

        if ($user->isDirty('password')) {
            $user->last_password_change_at = now();
        }

        if ($user->isDirty(['password', 'email', 'phone', 'role_id', 'user_type']) || $blocked) {
            $user->token_version = (int) ($user->getOriginal('token_version') ?? 0) + 1;
        }
    }
}
