<?php

declare(strict_types=1);

namespace Modules\Contact\Http\Requests;

use App\Http\Requests\ApiMasterRequest;

class ContactRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'name'    => ['required', 'string', 'max:100'],
            'email'   => ['required', 'email'],
            'phone'   => ['nullable', 'string', 'max:20'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name'    => __('Name'),
            'email'   => __('Email'),
            'phone'   => __('Phone'),
            'subject' => __('Subject'),
            'message' => __('Message'),
        ];
    }
}
