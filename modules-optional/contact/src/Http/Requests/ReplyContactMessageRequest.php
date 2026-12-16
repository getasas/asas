<?php

declare(strict_types=1);

namespace Modules\Contact\Http\Requests;

use App\Http\Requests\ApiMasterRequest;

class ReplyContactMessageRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'reply' => ['required', 'string', 'max:5000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'reply' => __('Reply'),
        ];
    }
}
