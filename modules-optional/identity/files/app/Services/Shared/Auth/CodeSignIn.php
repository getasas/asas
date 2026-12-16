<?php

declare(strict_types=1);

namespace App\Services\Shared\Auth;

use App\Models\User;
use App\Support\Auth\SignInPolicy;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Modules\Verification\Facades\VerificationFacade;
use Modules\Verification\Models\Verification;

/**
 * Sign-in by a one-time code, for one door: the client and each extra app type (purpose `login`), or the admin
 * panel (purpose `admin-login`).
 *
 * - The request never creates an account and never says whether one exists: an unknown, wrong-door, inactive or
 *   banned account gets the same answer (status, body, headers) and counts against the same caps, only no code
 *   is sent. The code request is queued like every code, so the answer does not wait for the SMS or mail.
 * - A code is made for one purpose (`verifications.purpose`, checked inside Verification): a sign-in code never
 *   completes a reset or a sign-up, a code of the other door never signs this one in, and an old code with no
 *   purpose never signs anyone in.
 * - Every failure of the confirm step is one message, so a wrong code, an expired one, a made-up token and a
 *   refused account cannot be told apart. The account is checked again at confirm.
 */
final class CodeSignIn
{
    public const CLIENT = 'login';

    public const ADMIN = 'admin-login';

    /**
     * @param  list<string>  $fields  the login fields this door accepts ('email', 'phone')
     * @param  Closure(User): bool  $eligible  whether this door may sign the account in
     * @param  ?string  $phoneCode  the country code an app sends beside a number it typed without one
     */
    public function request(string $login, string $purpose, array $fields, Closure $eligible, ?string $phoneCode = null): JsonResponse
    {
        $field = self::fieldOf($login, $fields);

        if ($field === null) {
            return json(__('The selected login is invalid.'), status: 'fail', headerStatus: 422);
        }

        $target = SignInPolicy::normalize($field, $login, $phoneCode);

        if ($target === '') {
            return json(__('The phone number is not a valid mobile number.'), status: 'fail', headerStatus: 422);
        }

        $token = (string) generateVerificationToken('login_code');

        try {
            $account = User::query()->where($field, $target)->first();

            if (! $account || ! $eligible($account)) {
                # Nothing is sent, but the caps move exactly as for an account that gets a code.
                VerificationFacade::countSend($field, $target);

                return $this->sent($token);
            }

            VerificationFacade::send($field, $target, $token, $account->phone_code, $purpose);

            return $this->sent($token);
        } catch (ThrottleRequestsException $e) {
            return json($e->getMessage(), status: 'fail', headerStatus: 429)->withHeaders($e->getHeaders());
        } catch (\Throwable $e) {
            log_activity('CodeSignIn request', ['message' => $e->getMessage(), 'file' => __FILE__, 'line' => __LINE__], 'error');

            # The same answer as a sent code: a failure of the provider must not tell the two cases apart either.
            return $this->sent($token);
        }
    }

    /**
     * Confirm the code: the account, or the one failure answer.
     *
     * @param  list<string>  $fields
     * @param  Closure(User): bool  $eligible
     */
    public function confirm(array $data, string $purpose, array $fields, Closure $eligible): User|JsonResponse
    {
        $field = self::fieldOf((string) $data['login'], $fields);

        if ($field === null) {
            return $this->refused();
        }

        try {
            $verification = VerificationFacade::verify($field, (string) $data['code'], (string) $data['token'], SignInPolicy::normalize($field, (string) $data['login'], $data['phone_code'] ?? null), $purpose);
        } catch (\Throwable) {
            return $this->refused();
        }

        $user = User::query()->where($field, $verification['target'])->first();

        # The code is used up in every case: it never waits for another try.
        Verification::query()->where('token', (string) $data['token'])->delete();

        if (! $user || ! $eligible($user)) {
            return $this->refused();
        }

        $user->forceFill([$field.'_verified_at' => $user->{$field.'_verified_at'} ?? now(), 'last_login_at' => now()])->save();

        return $user;
    }

    private function sent(string $token): JsonResponse
    {
        return json(['verification_token' => $token], __('Verification code sent successfully'));
    }

    private function refused(): JsonResponse
    {
        return json(__('The code is not valid. Please request a new one.'), status: 'fail', headerStatus: 422);
    }

    /** @param  list<string>  $fields */
    private static function fieldOf(string $login, array $fields): ?string
    {
        $field = detectLoginField($login);

        return $field !== null && in_array($field, $fields, true) ? $field : null;
    }
}
