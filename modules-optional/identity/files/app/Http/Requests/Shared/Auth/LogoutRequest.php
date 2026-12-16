<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared\Auth;

use App\Http\Requests\ApiMasterRequest;

class LogoutRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'device_id' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'device_id' => __('Device ID'),
        ];
    }
}
