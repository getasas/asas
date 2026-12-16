<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared\Auth;

use App\Http\Requests\ApiMasterRequest;

/**
 * Resend a code by the token register or forgot-password returned (the same `token` verify takes).
 * `login`, when given, must be the address the code went to.
 */
class ResendCodeRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'login' => ['nullable', 'string', 'max:255'],
            'phone_code' => ['nullable', 'string', 'max:5'],
        ];
    }

    public function attributes(): array
    {
        return [
            'login' => __('Email or Phone'),
            'token' => __('Token'),
        ];
    }
}
