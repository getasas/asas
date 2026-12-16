<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use App\Http\Resources\Shared\LoginResource;
use App\Models\User;
use App\Services\Shared\Auth\CodeSignIn;
use Illuminate\Http\JsonResponse;

/**
 * Admin authentication service.
 *
 * Handles admin-specific login with user type validation.
 * Uses the shared LoginResource for consistent response shape
 * across admin and client auth flows.
 *
 * @package App\Services\Admin\Auth
 */
class AdminAuthService
{
    # ── Login ─────────────────────────────────────────────────────────────────

    /**
     * Authenticate an admin user.
     *
     * @param  array  $data  Validated login data
     * @return JsonResponse
     */
    public function login(array $data): JsonResponse
    {
        $loginField  = detectLoginField($data['login']);
        $credentials = [
            $loginField => $data['login'],
            'password'  => $data['password'],
        ];

        $token = auth('api')->attempt($credentials);

        if (! $token) {
            return json(__('Invalid email or password, please try again!'), status: 'fail', headerStatus: 422);
        }

        $user = auth('api')->user();

        # Guard: must be an admin user type
        if (! $this->isAdminType($user)) {
            auth('api')->logout();

            return json(__('Access denied. Admin account required.'), status: 'fail', headerStatus: 403);
        }

        # Guard: banned account
        if ($user->is_ban) {
            auth('api')->logout();

            return json(__('Your account has been banned.'), status: 'fail', headerStatus: 422);
        }

        $user->token = $token;

        $user->loadMissing([
            'media',
            'role.permissions:id,name',
            'permissions:id,name',
        ]);

        return json(LoginResource::make($user), __('You logged in successfully'));
    }

    # ── Login by code (identity.admin-login = code | both) ───────────────────────────────────────────────

    /**
     * Send a sign-in code to an admin. Unknown, client, inactive and banned accounts get the same answer and the
     * same send caps, and no code: the answer never says whether an admin exists, and no account is ever made.
     *
     * @param  array  $data  Validated request data (login)
     */
    public function requestLoginCode(array $data): JsonResponse
    {
        return $this->codeSignIn()->request($data['login'], CodeSignIn::ADMIN, self::codeFields(), $this->mayCodeSignIn(...), $data['phone_code'] ?? null);
    }

    /**
     * Confirm an admin sign-in code and sign in. A code of the client door never opens this door and the other way round.
     *
     * @param  array  $data  Validated request data (login, code, token)
     */
    public function verifyLoginCode(array $data): JsonResponse
    {
        $user = $this->codeSignIn()->confirm($data, CodeSignIn::ADMIN, self::codeFields(), $this->mayCodeSignIn(...));

        if ($user instanceof JsonResponse) {
            return $user;
        }

        $user->token = auth('api')->login($user);

        $user->loadMissing(['media', 'role.permissions:id,name', 'permissions:id,name']);

        log_activity('Admin code sign-in', ['user_id' => $user->id, 'ip' => request()->ip()]);

        return json(LoginResource::make($user), __('You logged in successfully'));
    }

    /** The admin panel takes an email or a phone whatever the app's sign-in mode is (`identity.signin`). */
    private static function codeFields(): array
    {
        return ['email', 'phone'];
    }

    /** An account this door may sign in by code: an admin type, active and not banned. */
    private function mayCodeSignIn(User $user): bool
    {
        return $this->isAdminType($user) && (bool) $user->is_active && ! $user->is_ban;
    }

    private function codeSignIn(): CodeSignIn
    {
        return app(CodeSignIn::class);
    }

    # ── Logout ────────────────────────────────────────────────────────────────

    /**
     * Logout the admin user.
     *
     * @param  array  $data  Validated logout data
     * @return JsonResponse
     */
    public function logout(array $data): JsonResponse
    {
        try {
            if (isset($data['device_id']) && UserRelations::has('devices')) {
                auth('api')->user()->devices()->where('device_id', $data['device_id'])->delete();
            }
        } catch (\Exception $e) {
            return json(__('Invalid device tokens related to this account!'), status: 'fail', headerStatus: 422);
        }

        auth('api')->logout();

        return json(__('You logged out successfully'));
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Check if user has an admin-allowed type: the same list rbac.auto uses (config/rbac.php admin_types,
     * with the project's extra staff types).
     *
     * @param  User  $user
     * @return bool
     */
    private function isAdminType(User $user): bool
    {
        return in_array($user->user_type, (array) config('rbac.admin_types', []), true);
    }
}
