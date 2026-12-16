<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Auth;

use App\Http\Requests\ApiMasterRequest;

class AdminLoginRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'login'    => ['required', 'string'],
            'password' => ['required', 'string', 'min:6'],
        ];
    }

    public function attributes(): array
    {
        return [
            'login'    => __('Email'),
            'password' => __('Password'),
        ];
    }
}
