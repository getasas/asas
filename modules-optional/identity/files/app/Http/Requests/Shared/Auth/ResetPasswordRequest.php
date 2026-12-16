<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared\Auth;

use App\Http\Requests\ApiMasterRequest;

class ResetPasswordRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'token'                 => ['required', 'string'],
            'password'              => ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'token'    => __('Token'),
            'password' => __('New Password'),
        ];
    }
}
