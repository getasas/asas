<?php

declare(strict_types=1);

namespace App\Services\Admin\Commands;

use App\Http\Resources\Shared\ProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Command service for admin profile write operations.
 *
 * @package App\Services\Admin\Commands
 */
class ProfileCommandService
{
    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * Update the authenticated admin's profile fields.
     *
     * @param  array  $data  Validated profile data
     * @return JsonResponse
     */
    public function update(array $data): JsonResponse
    {
        $user = Auth::user();
        $user->update($data);

        return json(ProfileResource::make($user->fresh()), __('Profile updated successfully'));
    }

    /**
     * Change the authenticated admin's password.
     *
     * @param  array  $data  Validated data (current_password, password)
     * @return JsonResponse
     *
     * @throws ValidationException
     */
    public function changePassword(array $data): JsonResponse
    {
        $user = Auth::user();

        # An account that signs in by code has no password to change.
        if (empty($user->password)) {
            return json(__('This account has no password.'), status: 'fail', headerStatus: 422);
        }

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('The current password is incorrect.')],
            ]);
        }

        $user->update([
            'password' => Hash::make($data['password']),
        ]);

        # The change ended every token of this admin (token_version), this one included: answer with a new one
        # so the dashboard stays signed in.
        return json(['token' => auth('api')->login($user->refresh())], __('Password changed successfully'));
    }
}
