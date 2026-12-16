<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Http\Requests;

use Illuminate\Support\Facades\Hash;

/**
 * Linking adds a way into the account that a password change does not remove, so an account with a password
 * confirms it: a stolen access token is not enough.
 */
class LinkRequest extends SignInRequest
{
    public function rules(): array
    {
        $user  = $this->user();
        $rules = $this->tokenRules();

        if ($user?->password) {
            $rules['password'] = ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($user) {
                if (! Hash::check((string) $value, $user->password)) {
                    $fail(__('The password is incorrect.'));
                }
            }];
        }

        return $rules;
    }
}
