<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared\Auth;

use App\Http\Requests\ApiMasterRequest;

/** Confirm a sign-in code (the token the code request returned) and sign in. */
class LoginCodeVerifyRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'login'        => ['required', 'string', 'max:255'],
            'phone_code' => ['nullable', 'string', 'max:5'],
            'code'         => ['required', 'string', 'max:10'],
            'token'        => ['required', 'string', 'max:255'],
            'device_id'    => ['nullable', 'string', 'max:255'],
            'device_token' => ['nullable', 'string', 'max:500'],
            'device_type'  => ['nullable', 'in:ios,android,web'],
        ];
    }

    public function attributes(): array
    {
        return [
            'login'        => __('Email or Phone'),
            'code'         => __('Verification Code'),
            'token'        => __('Token'),
            'device_token' => __('Device Token'),
            'device_type'  => __('Device Type'),
        ];
    }
}
