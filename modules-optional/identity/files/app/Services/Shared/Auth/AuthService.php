<?php

declare(strict_types=1);

namespace App\Services\Shared\Auth;

use App\Http\Resources\Shared\LoginResource;
use App\Models\User;
use App\Support\Auth\SignInPolicy;
use App\Support\Auth\TokenVersion;
use App\Support\Auth\TypeAccess;
use App\Support\Auth\UserTypes;
use App\Support\Modules\UserRelations;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Verification\Facades\VerificationFacade;
use Tymon\JWTAuth\Exceptions\JWTException;

/**
 * Client authentication service handling all auth business logic.
 *
 * Encapsulates login, registration, verification, password reset,
 * token management, and device registration. Uses the shared
 * LoginResource for consistent user payload across all auth endpoints.
 *
 * @package App\Services\Shared\Auth
 */
class AuthService
{
    # ── Login ─────────────────────────────────────────────────────────────────

    /**
     * Authenticate a user with login (email/phone) and password.
     *
     * @param  array  $data  Validated request data
     * @return JsonResponse
     */
    public function login(array $data): JsonResponse
    {
        $loginField = SignInPolicy::field($data['login']);

        if ($loginField === null) {
            return json(__('Invalid email or password, please try again!'), status: 'fail', headerStatus: 422);
        }

        $credentials = [
            $loginField => SignInPolicy::normalize($loginField, $data['login'], $data['phone_code'] ?? null),
            'password'  => $data['password'],
        ];

        $token = auth('api')->attempt($credentials);

        if (! $token) {
            return json(__('Invalid email or password, please try again!'), status: 'fail', headerStatus: 422);
        }

        $user = auth('api')->user();

        # Guard: banned account
        if ($user->is_ban ?? false) {
            auth('api')->logout();

            return json(__('Your account has been banned.'), status: 'fail', headerStatus: 422);
        }

        # Register device for push notifications
        $this->registerDevice($user, $data);

        $user->token = $token;

        return json(LoginResource::make($user), __('You logged in successfully'));
    }

    # ── Login by code ─────────────────────────────────────────────────────────

    /**
     * Ask for a sign-in code (the client door or an extra app type's). Never creates an account and never says
     * whether one exists.
     *
     * @param  array  $data  Validated request data
     */
    public function requestLoginCode(array $data): JsonResponse
    {
        return $this->codeSignIn()->request($data['login'], CodeSignIn::CLIENT, SignInPolicy::acceptedFields(), $this->mayCodeSignIn(...), $data['phone_code'] ?? null);
    }

    /**
     * Confirm a sign-in code and sign in.
     *
     * @param  array  $data  Validated request data
     */
    public function verifyLoginCode(array $data): JsonResponse
    {
        $result = $this->codeSignIn()->confirm($data, CodeSignIn::CLIENT, SignInPolicy::acceptedFields(), $this->mayCodeSignIn(...));

        if ($result instanceof JsonResponse) {
            return $result;
        }

        $this->registerDevice($result, $data);

        $result->token = auth('api')->login($result);

        return json(LoginResource::make($result), __('You logged in successfully'));
    }

    /** An account this door may sign in by code: its own type, never an admin, active and not banned. */
    private function mayCodeSignIn(User $user): bool
    {
        return UserTypes::atDoor($user->user_type, UserTypes::door())
            && ! $user->isAdminAccount()
            && (bool) $user->is_active
            && ! $user->is_ban;
    }

    private function codeSignIn(): CodeSignIn
    {
        return app(CodeSignIn::class);
    }

    # ── Register ──────────────────────────────────────────────────────────────

    /**
     * Start a sign-up (client, or an extra type that signs up by itself) and send verification.
     *
     * @param  array  $data  Validated request data
     * @return JsonResponse
     */
    public function register(array $data): JsonResponse
    {
        if (! SignInPolicy::registrationOpen()) {
            return json(__('Registration is closed.'), status: 'fail', headerStatus: 403);
        }

        try {
            $token = generateVerificationToken('register');

            # The code goes to the email when one is given and allowed, otherwise to the phone.
            $byEmail = ! empty($data['email']) && in_array('email', SignInPolicy::registerFields(), true);

            $type   = $byEmail ? 'email' : 'phone';
            $target = SignInPolicy::normalize($type, $byEmail ? $data['email'] : ($data['phone'] ?? ''));

            # A new sign-up for the same target replaces what an earlier one left waiting.
            DB::table('verifications')->where('type', $type)->where('target', $target)->whereNotNull('payload')->update(['payload' => null]);

            if ($byEmail) {
                VerificationFacade::send('email', $target, $token);
            } else {
                VerificationFacade::send('phone', $target, $token, $data['phone_code'] ?? null);
            }

            # The name and password wait with the code (same token, same expiry); the password is kept as a hash only.
            # Sign-up by code (identity.signup=code) has no password: `code_signup` says so.
            # Only the identifier the code went to is kept: the other one is unproven and is added later with its own code.
            DB::table('verifications')->where('token', $token)->update(['payload' => json_encode([
                'full_name' => $data['full_name'],
                ...(isset($data['password']) ? ['password_hash' => Hash::make($data['password'])] : ['code_signup' => true]),
                # The type comes from the route the sign-up used, never from a request field.
                'user_type' => UserTypes::door(),
            ])]);

            return json([
                'verification_token' => $token,
            ], $byEmail
                ? __('A verification OTP has been sent to your email. Please verify your account to continue.')
                : __('A verification OTP has been sent to your phone. Please verify your account to continue.'), status: 'success', headerStatus: 201);
        } catch (ThrottleRequestsException $e) {
            return $this->tooManyCodes($e);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            log_activity('ClientAuth register', [
                'message' => $e->getMessage(),
                'file'    => __FILE__,
                'line'    => __LINE__,
            ], 'error');

            return json($e->getMessage(), status: 'fail', headerStatus: 500);
        }
    }

    # ── Verify ────────────────────────────────────────────────────────────────

    /**
     * Verify email/phone with the sent code.
     *
     * @param  array  $data  Validated request data
     * @return JsonResponse
     */
    public function verify(array $data): JsonResponse
    {
        $loginField = SignInPolicy::field($data['login']);

        if ($loginField === null) {
            return json(__('The selected login is invalid.'), status: 'fail', headerStatus: 422);
        }

        try {
            $verification = VerificationFacade::verify($loginField, $data['code'], $data['token'], SignInPolicy::normalize($loginField, $data['login'], $data['phone_code'] ?? null));

            $verifiedColumn = $loginField === 'phone' ? 'phone_verified_at' : 'email_verified_at';

            # The account is the one the code was sent to, never the raw request value.
            $target = $verification['target'];

            $user = User::query()->where($loginField, $target)->first();

            # What sign-up left waiting with this code (name and password hash), if anything.
            $row     = DB::table('verifications')->where('token', $data['token'])->first();
            $pending = $row && $row->payload ? (json_decode($row->payload, true) ?: []) : [];

            $door = UserTypes::door();

            # Closed registration: a code never creates an account.
            if (! $user && ! SignInPolicy::registrationOpen()) {
                return json(__('Registration is closed.'), status: 'fail', headerStatus: 403);
            }

            if ($user && $user->is_ban) {
                return json(__('Your account has been banned.'), status: 'fail', headerStatus: 422);
            }

            # A code alone never signs in an admin. The code stays confirmed, so a password reset still works.
            if ($user && $user->isAdminAccount()) {
                return json(SignInPolicy::adminPasswordLogin() ? __('Code confirmed. Admin accounts sign in with a password.') : __('Code confirmed.'));
            }

            # An account of another type: the code is confirmed, nothing changes and no token is issued.
            if ($user && ! UserTypes::atDoor($user->user_type, $door)) {
                return json(__('Code confirmed.'));
            }

            if ($user) {
                $user->forceFill([$verifiedColumn => now()])->save();

                # Sign-in by a code alone is an install option (identity.code-signin), off by default.
                # The code stays confirmed either way, so a password reset still works.
                if (! SignInPolicy::codeSignInEnabled()) {
                    return json(__('Code confirmed.'));
                }

                $user->forceFill(['last_login_at' => now()])->save();
            } else {
                # Only a sign-up creates an account: the code must come from register, which kept the name and password.
                # And only on the door that sign-up used, for a type that may sign up by itself.
                if ((empty($pending['password_hash']) && empty($pending['code_signup']))
                    || ($pending['user_type'] ?? 'client') !== $door
                    || ($door !== 'client' && UserTypes::createdBy($door) !== UserTypes::SELF)) {
                    return json(__('No sign-up is waiting for this code. Please register first.'), status: 'fail', headerStatus: 422);
                }

                $user = new User;
                $user->forceFill([
                    $loginField     => $target,
                    $verifiedColumn => now(),
                    'full_name'     => $pending['full_name'] ?? '',
                    'password'      => $pending['password_hash'] ?? null,
                    'last_login_at' => now(),
                    'is_active'     => true,
                    'user_type'     => $door,
                    ...($loginField === 'phone' ? ['phone_code' => $verification['phone_code'] ?? null] : []),
                ])->save();
            }

            # The waiting data is used up: nothing is left behind.
            DB::table('verifications')->where('token', $data['token'])->update(['payload' => null]);

            # Register device if provided
            $this->registerDevice($user, $data);

            $user->token = auth('api')->login($user);

            return json(LoginResource::make($user), $loginField === 'phone' ? __('Phone verified successfully') : __('Email verified successfully'));
        } catch (\Exception $e) {
            log_activity('ClientAuth verify', [
                'message' => $e->getMessage(),
                'file'    => __FILE__,
                'line'    => __LINE__,
            ], 'error');

            return json($e->getMessage(), status: 'fail', headerStatus: 422);
        }
    }

    # ── Resend Code ───────────────────────────────────────────────────────────

    /**
     * Resend verification code to the user.
     *
     * @param  array  $data  Validated request data
     * @return JsonResponse
     */
    public function resendCode(array $data): JsonResponse
    {
        try {
            # The same `token` verify takes. A login, when given, must be the address the code went to.
            $login  = isset($data['login']) && is_string($data['login']) ? $data['login'] : null;
            $field  = $login !== null ? SignInPolicy::field($login) : null;
            $target = $field !== null ? SignInPolicy::normalize($field, $login, $data['phone_code'] ?? null) : null;

            if ($login !== null && $field === null) {
                return json(__('The selected login is invalid.'), status: 'fail', headerStatus: 422);
            }

            $verification = VerificationFacade::resend($data['token'], $target);

            return json([
                'verification_token' => $verification['token'],
            ], __('Verification code sent successfully'));
        } catch (ThrottleRequestsException $e) {
            return $this->tooManyCodes($e);
        } catch (\Exception $e) {
            log_activity('ClientAuth resend', [
                'message' => $e->getMessage(),
                'file'    => __FILE__,
                'line'    => __LINE__,
            ], 'error');

            return json($e->getMessage(), status: 'fail', headerStatus: 422);
        }
    }

    # ── Forgot Password ───────────────────────────────────────────────────────

    /**
     * Send a password reset code.
     *
     * @param  array  $data  Validated request data
     * @return JsonResponse
     */
    public function forgotPassword(array $data): JsonResponse
    {
        $loginField = SignInPolicy::field($data['login']);

        if ($loginField === null) {
            return json(__('The selected login is invalid.'), status: 'fail', headerStatus: 422);
        }

        try {
            $target = SignInPolicy::normalize($loginField, $data['login'], $data['phone_code'] ?? null);

            if ($target === '') {
                return json(__('The phone number is not a valid mobile number.'), status: 'fail', headerStatus: 422);
            }

            $token = generateVerificationToken('forgot_password');

            # No account: nothing is sent (no SMS bill, no code to guess), and the answer is the same as when one is,
            # caps included, so the route does not tell who has an account.
            # An account of another type counts as no account here.
            # With sign-up by code, an account that has no password counts as no account too: a reset must not give a
            # code-only project a password it never asked for.
            $account = User::query()->where($loginField, $target)->first(['id', 'user_type', 'password']);

            if (! $account || ! UserTypes::atDoor($account->user_type, UserTypes::door()) || (SignInPolicy::signUpByCode() && $account->password === null)) {
                VerificationFacade::countSend($loginField, $target);

                return json(['verification_token' => (string) $token], __('Verification code sent successfully'));
            }

            $verification = VerificationFacade::send($loginField, $target, $token);

            return json([
                'verification_token' => $verification->token,
            ], __('Verification code sent successfully'));
        } catch (ThrottleRequestsException $e) {
            return $this->tooManyCodes($e);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            log_activity('ClientAuth forgotPassword', [
                'message' => $e->getMessage(),
                'file'    => __FILE__,
                'line'    => __LINE__,
            ], 'error');

            return json($e->getMessage(), status: 'fail', headerStatus: 422);
        }
    }

    # ── Reset Password ────────────────────────────────────────────────────────

    /**
     * Reset password using the verified token.
     *
     * @param  array  $data  Validated request data
     * @return JsonResponse
     */
    public function resetPassword(array $data): JsonResponse
    {
        try {
            $user = VerificationFacade::getUserByToken($data['token']);

            if (! UserTypes::atDoor($user->user_type, UserTypes::door())) {
                return json(__('Invalid token.'), status: 'fail', headerStatus: 422);
            }

            $user->update(['password' => $data['password']]);
            VerificationFacade::delete($data['token']);

            return json(__('Password reset successfully.'));
        } catch (\Exception $e) {
            log_activity('ClientAuth resetPassword', [
                'message' => $e->getMessage(),
                'file'    => __FILE__,
                'line'    => __LINE__,
            ], 'error');

            return json($e->getMessage(), status: 'fail', headerStatus: 422);
        }
    }

    # ── Logout ────────────────────────────────────────────────────────────────

    /**
     * Logout and optionally remove device token.
     *
     * @param  array  $data  Validated request data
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

    # ── Refresh ───────────────────────────────────────────────────────────────

    /**
     * Refresh the JWT token.
     *
     * @return JsonResponse
     */
    public function refresh(): JsonResponse
    {
        $ended = fn () => json(__('Your session has ended. Please sign in again.'), status: 'fail', headerStatus: 401);

        try {
            $guard = auth('api');
            $token = app('tymon.jwt')->setRequest(request())->getToken();

            if (! $token) {
                return $ended();
            }

            # Signature only (an expired token is fine here); the refresh below checks the window and the blacklist.
            $claims = $guard->manager()->getJWTProvider()->decode((string) $token);
            $user   = User::query()->find($claims['sub'] ?? null);

            # This route reads the token itself, so it asks TypeAccess itself.
            if (! $user || ! TokenVersion::matches($user, (int) ($claims['tv'] ?? 0)) || ! TypeAccess::allows($user->user_type, request()->route())) {
                return $ended();
            }

            if ($user->isInActiveUser || $user->role?->isInActiveRole) {
                return json(__('Your account has been deactivated, contact with the administrator.'), status: 'fail', headerStatus: 403);
            }

            return json(['token' => $guard->refresh()], __('Token refreshed.'));
        } catch (JWTException) {
            return $ended();
        }
    }

    # ── Me ────────────────────────────────────────────────────────────────────

    /**
     * Get current authenticated user profile.
     *
     * @return JsonResponse
     */
    public function me(): JsonResponse
    {
        $user = auth('api')->user();

        return json(LoginResource::make($user), __('User profile retrieved.'));
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    /**
     * A send cap was reached: 429 in the envelope, with Retry-After.
     */
    private function tooManyCodes(ThrottleRequestsException $e): JsonResponse
    {
        return json($e->getMessage(), status: 'fail', headerStatus: 429)->withHeaders($e->getHeaders());
    }

    /**
     * Register device token for push notifications.
     */
    public function registerDevice(User $user, array $data): void
    {
        if (UserRelations::has('devices') && ! empty($data['device_token']) && ! empty($data['device_type'])) {
            $deviceId = $data['device_id'] ?? null;
            if ($deviceId) {
                $user->devices()->updateOrCreate(
                    ['device_id' => $deviceId],
                    ['token' => $data['device_token'], 'type' => $data['device_type']],
                );
            }
        }
    }
}
