<?php

declare(strict_types=1);

namespace App\Http\Requests\Client\Notification;

use App\Http\Requests\ApiMasterRequest;

class NotificationPreferencesRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'allow_notifications' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'allow_notifications' => __('Allow Notifications'),
        ];
    }
}
