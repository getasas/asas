<?php

declare(strict_types=1);

namespace App\Services\Client;

use App\Http\Resources\Shared\LoginResource;
use App\Models\User;
use App\Notifications\ContactChangedNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Verification\Channels\SmsChannel;
use Modules\Verification\Facades\VerificationFacade;
use Modules\Verification\Models\Verification;

/**
 * Changes a user's email or phone only after a code sent to the NEW address is confirmed.
 *
 * The code is tied to the user (verifications.verifiable), so no one else can confirm it. Applying the change
 * ends every older token of the user (token_version, see UserObserver), returns a new one and tells the old
 * address after commit.
 */
class ContactChangeService
{
    public function request(User $user, string $type, string $value): JsonResponse
    {
        if ($user->{$type} === $value) {
            $same = match ($type) {
                'phone' => __('This is already the phone number on your account.'),
                default => __('This is already the email on your account.'),
            };

            return json($same, status: 'fail', headerStatus: 422);
        }

        $token = (string) Str::uuid();

        try {
            $verification = VerificationFacade::send($type, $value, $token);
        } catch (ThrottleRequestsException $e) {
            return json($e->getMessage(), status: 'fail', headerStatus: 429)->withHeaders($e->getHeaders());
        }

        $verification->verifiable()->associate($user)->save();

        return json(
            ['token' => $token, 'type' => $type, 'target' => $verification->target],
            __('A code was sent to the new address. Confirm it to finish the change.'),
        );
    }

    public function confirm(User $user, string $token, string $code): JsonResponse
    {
        $verification = Verification::query()->where('token', $token)->ofVerifiable($user)->first();

        # Same answer for an unknown token and for a code that belongs to someone else.
        if (! $verification) {
            return json(__('Expired or invalid verification code.'), status: 'fail', headerStatus: 422);
        }

        try {
            VerificationFacade::verify($verification->type, $code, $token, $verification->target);
        } catch (\Exception $e) {
            return json($e->getMessage(), status: 'fail', headerStatus: 422);
        }

        $field = $verification->type;
        $new   = $verification->target;
        $old   = $user->{$field};
        $oldCc = $user->phone_code;
        $taken = match ($field) {
            'phone' => __('This phone number is already used by another account.'),
            default => __('This email is already used by another account.'),
        };

        # Someone may have taken the address since the code was sent.
        if (User::withTrashed()->where($field, $new)->whereKeyNot($user->getKey())->exists()) {
            $verification->delete();

            return json($taken, status: 'fail', headerStatus: 422);
        }

        try {
            DB::transaction(function () use ($user, $verification, $field, $new): void {
                $user->forceFill([
                    $field                => $new,
                    $field.'_verified_at' => now(),
                    ...($field === 'phone' ? ['phone_code' => $verification->phone_code] : []),
                ])->save();

                $verification->delete();
            });
        } catch (UniqueConstraintViolationException) {
            return json($taken, status: 'fail', headerStatus: 422);
        }

        if (filled($old)) {
            Notification::route($field === 'phone' ? SmsChannel::class : 'mail', $field === 'phone'
                ? ['number' => $old, 'phone_code' => $oldCc ?: $verification->phone_code]
                : $old)->notify((new ContactChangedNotification($field))->locale($user->preferredLocale()));
        }

        # Every older token died with the change; this one carries the new token version.
        $user->token = auth('api')->login($user);

        return json(LoginResource::make($user), $field === 'phone' ? __('Phone changed successfully') : __('Email changed successfully'));
    }
}
