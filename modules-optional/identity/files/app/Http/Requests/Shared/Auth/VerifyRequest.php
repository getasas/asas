<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared\Auth;

use App\Http\Requests\ApiMasterRequest;

class VerifyRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'login' => ['required', 'string'],
            'phone_code' => ['nullable', 'string', 'max:5'],
            'code'  => ['required', 'string', 'max:10'],
            'token' => ['required', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'login' => __('Email or Phone'),
            'code'  => __('Verification Code'),
            'token' => __('Token'),
        ];
    }
}
