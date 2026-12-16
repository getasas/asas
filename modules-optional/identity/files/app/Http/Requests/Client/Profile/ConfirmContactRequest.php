<?php

declare(strict_types=1);

namespace App\Http\Requests\Client\Profile;

use App\Http\Requests\ApiMasterRequest;

/** Confirms an email or phone change with the code sent to the new address. */
class ConfirmContactRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'code'  => ['required', 'string', 'max:10'],
        ];
    }
}
