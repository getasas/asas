<?php

declare(strict_types=1);

namespace App\Http\Requests\Client\Profile;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Support\Facades\Hash;

/**
 * Confirms account deletion: the current password when the account has one; accounts that sign in
 * with a phone code only (no password) confirm with `confirm=true`.
 */
class DeleteAccountRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $user = $this->user();

        if ($user?->password) {
            return [
                'password' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($user) {
                    if (! Hash::check((string) $value, $user->password)) {
                        $fail(__('The password is incorrect.'));
                    }
                }],
            ];
        }

        return ['confirm' => ['required', 'accepted']];
    }
}
