<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Notification;

use App\Http\Requests\ApiMasterRequest;

class SendNotificationRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'title'      => ['required', 'string', 'max:200'],
            'body'       => ['required', 'string', 'max:1000'],
            'target'     => ['required', 'in:broadcast,targeted'],
            'user_ids'   => ['required_if:target,targeted', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title'    => __('Title'),
            'body'     => __('Message Body'),
            'target'   => __('Target'),
            'user_ids' => __('User IDs'),
        ];
    }
}
