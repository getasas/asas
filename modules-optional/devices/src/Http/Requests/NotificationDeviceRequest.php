<?php

declare(strict_types=1);

namespace Modules\Devices\Http\Requests;

use App\Http\Requests\ApiMasterRequest;

class NotificationDeviceRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'device_id'    => ['required', 'string', 'max:255'],
            'device_token' => ['required', 'string', 'max:500'],
            'device_type'  => ['required', 'in:ios,android,web'],
        ];
    }

    public function attributes(): array
    {
        return [
            'device_id'    => __('Device ID'),
            'device_token' => __('Device Token'),
            'device_type'  => __('Device Type'),
        ];
    }
}
