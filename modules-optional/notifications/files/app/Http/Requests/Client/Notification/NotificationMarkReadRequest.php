<?php

declare(strict_types=1);

namespace App\Http\Requests\Client\Notification;

use App\Http\Requests\ApiMasterRequest;

class NotificationMarkReadRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'ids'   => ['sometimes', 'array'],
            'ids.*' => ['uuid'],
            'all'   => ['sometimes', 'boolean'],
        ];
    }
}
