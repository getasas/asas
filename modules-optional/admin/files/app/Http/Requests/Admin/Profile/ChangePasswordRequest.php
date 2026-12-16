<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Profile;

use App\Http\Requests\ApiMasterRequest;

class ChangePasswordRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password'         => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function attributes(): array
    {
        return [
            'current_password' => __('Current Password'),
            'password'         => __('New Password'),
        ];
    }
}
