<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared\Auth;

use App\Http\Requests\ApiMasterRequest;

/** Ask for a sign-in code. The answer never says whether the account exists. */
class LoginCodeRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'phone_code' => ['nullable', 'string', 'max:5'],
        ];
    }

    public function attributes(): array
    {
        return [
            'login' => __('Email or Phone'),
        ];
    }
}
