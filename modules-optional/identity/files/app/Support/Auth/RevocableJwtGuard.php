<?php

declare(strict_types=1);

namespace App\Support\Auth;

use Illuminate\Auth\Access\AuthorizationException;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\JWTGuard;

/**
 * The `api` guard (driver `jwt-revocable`): a JWT signs in only while its `tv` claim equals the user's
 * `token_version`. The version goes up on a password change, a block or ban and a confirmed email or phone
 * change (UserObserver), so every token issued before stops working at once, wherever it is.
 * A token without `tv` counts as version 0. No extra query: the guard loads the user anyway.
 *
 * It also keeps each user type to its routes (TypeAccess, option identity.user-types): the wrong type is
 * nobody on a public route and gets 403 `wrong_user_type` on a protected one, and gets no token there.
 */
class RevocableJwtGuard extends JWTGuard
{
    public function user()
    {
        $user = $this->user;

        if ($user === null) {
            $user = parent::user();

            if ($user === null) {
                return null;
            }

            if (! TokenVersion::matches($user, $this->tokenVersion())) {
                $this->user = null;
                # The shell's 401 answer reads this and sends error_code `token_revoked` (apart from an expired or missing token).
                $this->request->attributes->set('auth_failure', 'token_revoked');

                return null;
            }
        }

        # Asked on every call: whoever read the user first may have done it before the route was known.
        if (! TypeAccess::allows($user->user_type ?? null, $this->request->route())) {
            $this->request->attributes->set('auth_failure', 'wrong_user_type');

            return null;
        }

        return $user;
    }

    /**
     * A token is never issued on a route the account's type does not belong to.
     *
     * @throws AuthorizationException
     */
    public function login(JWTSubject $user)
    {
        if (! TypeAccess::allows($user->user_type ?? null, $this->request->route())) {
            throw new AuthorizationException(__('This account cannot use this part of the app.'));
        }

        return parent::login($user);
    }

    /** attempt(): the wrong door answers like a wrong password, so it says nothing about the account. */
    protected function hasValidCredentials($user, $credentials)
    {
        return parent::hasValidCredentials($user, $credentials)
            && TypeAccess::allows($user->user_type ?? null, $this->request->route());
    }

    private function tokenVersion(): int
    {
        try {
            return (int) ($this->jwt->getClaim('tv') ?? 0);
        } catch (JWTException) {
            return -1;
        }
    }
}
