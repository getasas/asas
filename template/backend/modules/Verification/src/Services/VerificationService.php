<?php

namespace Modules\Verification\Services;

use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Verification\Events\VerificationCompleted;
use Modules\Verification\Models\Verification;
use Modules\Verification\Resolvers\NotificationResolver;
use Modules\Verification\Support\ContactNormalizer;
use Modules\Verification\Support\PhoneRules;

/**
 * One-time codes by email or SMS.
 *
 * - One live code per address: a new send removes the older codes not yet confirmed.
 * - A code is kept as a keyed hash, never as typed; it allows `max_attempts` wrong tries, then it is dead.
 * - Sends (send and resend together) are capped per address and per IP (`limits`); a capped call answers 429.
 */
class VerificationService
{
    public function __construct(protected NotificationResolver $notificationResolver) {}

    /**
     * @throws ValidationException
     * @throws ThrottleRequestsException
     * @throws Exception
     */
    public function send(string $type, string $target, string $token, ?string $phone_code = null, ?string $purpose = null): Verification
    {
        $this->validateType($type);
        $target     = $this->validTarget($type, $target, $phone_code);
        # The country of the number, so a code reaches the right country's phone and the account keeps it.
        $phone_code = $type === 'phone' ? (PhoneRules::countryOf($target) ?? PhoneRules::default()) : null;

        $this->countSend($type, $target);

        # One live code per address: older codes not yet confirmed stop working.
        Verification::query()->where('type', $type)->where('target', $target)
            ->whereNull('verified_at')->where('token', '!=', $token)->delete();

        $code = $this->generateCode();

        $verification = Verification::query()->updateOrCreate(
            [
                'token'  => $token,
                'type'   => $type,
                'target' => $target,
            ],
            [
                'code'        => $this->hash($code, $purpose),
                'expires_at'  => now()->addMinutes((int) config('verification.expires_in_minutes', 10)),
                'verified_at' => null,
                'attempts'    => 0,
                'phone_code'  => $phone_code,
                # Only a flow that names a purpose writes the column, so a project without it never needs it.
                ...($purpose !== null ? ['purpose' => $purpose] : []),
            ]
        );

        $this->notify($verification, $code, 'send');

        return $verification;
    }

    /**
     * Sends a NEW code for a token (the old one stops working). `$target`, when given, must be the address of
     * the token. Counted against the same caps as send.
     *
     * @throws ThrottleRequestsException
     * @throws Exception
     */
    public function resend(string $token, ?string $target = null): Verification
    {
        $verification = Verification::query()->where('token', $token)->first();

        # A target, when the caller gives one, must be the one the code went to (same message as an unknown token).
        if (! $verification || ($target !== null && ! hash_equals(mb_strtolower($verification->target), mb_strtolower(trim($target))))) {
            throw new Exception(__('Invalid or expired verification token.'));
        }

        if ($verification->verified_at) {
            throw new Exception(__('This verification has already been completed.'));
        }

        # A code with a purpose (sign-in by code) is never resent by token: the caller asks again, so a made-up
        # token and a real one cannot be told apart by trying to resend.
        if (filled($verification->purpose)) {
            throw new Exception(__('Invalid or expired verification token.'));
        }

        $this->countSend($verification->type, $verification->target);

        $code = $this->generateCode();

        $verification->forceFill([
            'code'       => $this->hash($code),
            'expires_at' => now()->addMinutes((int) config('verification.expires_in_minutes', 10)),
            'attempts'   => 0,
        ])->save();

        $this->notify($verification, $code, 'resend');

        return $verification;
    }

    /**
     * Counts one send for an address and the caller's IP, or refuses with 429 when a cap is reached.
     * Public so a caller that sends nothing (an address with no account) answers exactly like one that sends.
     *
     * @throws ThrottleRequestsException
     */
    public function countSend(string $type, string $target): void
    {
        $address = sha1($type.':'.mb_strtolower($target));
        $caps    = [
            ['verification:sends:10m:'.$address, (int) config('verification.limits.per_target_10_minutes', 3), 600],
            ['verification:sends:day:'.$address, (int) config('verification.limits.per_target_day', 10), 86400],
            ['verification:sends:ip:'.sha1((string) request()->ip()), (int) config('verification.limits.per_ip_hour', 20), 3600],
        ];

        foreach ($caps as [$key, $max]) {
            if ($max > 0 && RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);

                throw new ThrottleRequestsException(
                    __('Too many codes requested. Please wait :seconds seconds.', ['seconds' => $seconds]),
                    null,
                    ['Retry-After' => $seconds],
                );
            }
        }

        foreach ($caps as [$key, $max, $decay]) {
            if ($max > 0) {
                RateLimiter::hit($key, $decay);
            }
        }
    }

    /**
     * Confirms a code. `$target` is the email or phone the caller claims: it must be the one the code was
     * sent to, otherwise a code received on one address would prove ownership of another.
     *
     * @throws Exception
     */
    public function verify(string $type, string $code, string $token, string $target, ?string $purpose = null): array
    {
        try {
            $verification = Verification::query()->where('token', $token)->where('type', $type)->firstOrFail();

            # A code made for one purpose (or for none) confirms only that purpose: a sign-in code never completes a
            # reset or a sign-up, and an old code with no purpose never signs anyone in. Same answer as an unknown token.
            if ((string) $verification->purpose !== (string) $purpose) {
                throw new ModelNotFoundException;
            }

            # Same message as an unknown token: do not say which part was wrong.
            if (! hash_equals(mb_strtolower($verification->target), mb_strtolower(trim($target)))) {
                throw ValidationException::withMessages(['code' => __('Expired or invalid verification code.')]);
            }

            if ($verification->verified_at !== null) {
                throw ValidationException::withMessages(['code' => __('Verification code has already been verified.')]);
            }

            if (Carbon::parse($verification->expires_at)->isPast()) {
                throw ValidationException::withMessages(['code' => __('Verification code has expired.')]);
            }

            # Take one try before comparing, in one statement, so parallel guesses cannot pass the cap.
            $max   = max(1, (int) config('verification.max_attempts', 3));
            $taken = Verification::query()->whereKey($verification->getKey())->where('attempts', '<', $max)->increment('attempts');

            if ($taken === 0) {
                throw ValidationException::withMessages(['code' => __('Too many wrong codes. Please request a new code.')]);
            }

            if (! hash_equals((string) $verification->code, $this->hash($code, $purpose))) {
                throw ValidationException::withMessages(['code' => __('Invalid verification code.')]);
            }

            # A correct code is used once, even by two requests at the same moment.
            $confirmed = Verification::query()->whereKey($verification->getKey())->whereNull('verified_at')->update(['verified_at' => now()]);

            if ($confirmed === 0) {
                throw ValidationException::withMessages(['code' => __('Verification code has already been verified.')]);
            }

            $verification->refresh();

            event(new VerificationCompleted($verification));

            return [
                'is_verified' => true,
                'token'       => $verification->token,
                'target'      => $verification->target,
                'phone_code'  => $verification->phone_code,
            ];
        } catch (ModelNotFoundException $e) {
            throw ValidationException::withMessages(['code' => __('Expired or invalid verification code.')]);
        } catch (Exception $e) {
            log_activity('error', [
                'message' => 'VerificationFacade check failed',
                'error'   => $e->getMessage(),
                'type'    => $type,
            ]);

            throw new Exception($e->getMessage());
        }
    }

    /**
     * The account of a CONFIRMED token. The token alone proves nothing (the caller received it from the
     * send endpoint); only a confirmed code proves control of the email or phone.
     *
     * @return Model
     *
     * @throws ValidationException
     */
    public function getUserByToken($token)
    {
        $verification = Verification::query()->where('token', $token)->first();
        if (! $verification) {
            throw ValidationException::withMessages(['token' => __('Invalid token.')]);
        }

        # Only the old flows (reset) use a token to find an account: a sign-in code never does.
        if (filled($verification->purpose)) {
            throw ValidationException::withMessages(['token' => __('Invalid token.')]);
        }

        if (Carbon::parse($verification->expires_at)->isPast()) {
            throw ValidationException::withMessages(['token' => __('Token has expired.')]);
        }

        if ($verification->verified_at === null) {
            throw ValidationException::withMessages(['token' => __('Verification code has not been confirmed yet.')]);
        }

        $model = config('auth.providers.users.model');

        if (! is_string($model) || ! class_exists($model)) {
            throw ValidationException::withMessages(['token' => __('This token is not associated with any user.')]);
        }

        $user = $model::query()->where($verification->type, $verification->target)->first();
        if (! $user) {
            throw ValidationException::withMessages(['token' => __('This token is not associated with any user.')]);
        }

        return $user;
    }

    /**
     * @throws ValidationException
     */
    public function delete($token): void
    {
        $verification = Verification::query()->where('token', $token)->first();
        if (! $verification) {
            throw ValidationException::withMessages(['token' => __('Invalid token.')]);
        }

        $verification->delete();
    }

    # ## Helpers ###

    /** Where to send: the target, and for a phone the country code too, so the SMS layer builds "+<code><number>". */
    private function route(string $type, string $target, ?string $phoneCode): string|array
    {
        return $type === 'phone' && filled($phoneCode) ? ['number' => $target, 'phone_code' => $phoneCode] : $target;
    }

    /**
     * @throws Exception
     */
    private function notify(Verification $verification, string $code, string $action): void
    {
        try {
            $notification = $this->notificationResolver->resolve($verification->type, $code);
            $channel      = $this->notificationResolver->resolveChannel($verification->type);

            # The code is written in the language of the request that asked for it, also when the queue sends it.
            Notification::route($channel, $this->route($verification->type, $verification->target, $verification->phone_code))
                ->notify($notification->locale(app()->getLocale()));
        } catch (Exception $e) {
            log_activity('error', [
                'message' => "Verification {$action} failed",
                'error'   => $e->getMessage(),
                'type'    => $verification->type,
            ]);

            throw new Exception(__('Unable to send verification. Please try again later.'));
        }
    }

    /**
     * The address in its one stored form, or a validation error (a phone outside the accepted country included).
     *
     * @throws ValidationException
     */
    private function validTarget(string $type, string $target, ?string $phoneCode): string
    {
        $normalized = ContactNormalizer::target($type, $target, $phoneCode);

        if ($normalized === null) {
            throw ValidationException::withMessages([
                'login' => $type === 'phone' ? __('The phone number is not a valid mobile number.') : __('The email address is not valid.'),
            ]);
        }

        return $normalized;
    }

    /** Keyed hash of a code: a leaked table row does not give the code back without the app key. */
    protected function hash(string $code, ?string $purpose = null): string
    {
        # The purpose is part of what is hashed, so a code cannot be moved to another flow by editing its row.
        return hash_hmac('sha256', $purpose === null || $purpose === '' ? $code : $code.'|'.$purpose, (string) config('app.key'));
    }

    /**
     * Random numeric code of `code_length` digits (6 at least). A fixed code (VERIFICATION_FIXED_CODE) is
     * honoured only outside production.
     */
    protected function generateCode(): string
    {
        $fixed = config('verification.fixed_code');

        if ($fixed && ! app()->isProduction()) {
            return (string) $fixed;
        }

        $length = max(6, (int) config('verification.code_length', 6));

        return str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
    }

    /**
     * @throws ValidationException
     */
    protected function validateType(string $type): void
    {
        if (! in_array($type, config('verification.supported_types'))) {
            throw ValidationException::withMessages(['type' => __('Unsupported verification type.')]);
        }
    }
}
