<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared\Auth;

use App\Http\Requests\ApiMasterRequest;

class ForgotPasswordRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'login' => ['required', 'string'],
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
