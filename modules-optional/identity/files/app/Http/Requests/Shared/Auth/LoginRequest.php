<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared\Auth;

use App\Http\Requests\ApiMasterRequest;

class LoginRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'login'        => ['required', 'string'],
            'phone_code' => ['nullable', 'string', 'max:5'],
            'password'     => ['required', 'string', 'min:6'],
            'device_id'    => ['nullable', 'string', 'max:255'],
            'device_token' => ['nullable', 'string', 'max:500'],
            'device_type'  => ['nullable', 'in:ios,android,web'],
        ];
    }

    public function attributes(): array
    {
        return [
            'login'        => __('Email or Phone'),
            'password'     => __('Password'),
            'device_token' => __('Device Token'),
            'device_type'  => __('Device Type'),
        ];
    }
}
