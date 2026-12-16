<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Requests;

use App\Http\Requests\ApiMasterRequest;

class AcceptRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'consents'   => ['required', 'array', 'min:1', 'max:10'],
            'consents.*' => ['required', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'consents'   => __('Accepted versions'),
            'consents.*' => __('Accepted versions'),
        ];
    }
}
