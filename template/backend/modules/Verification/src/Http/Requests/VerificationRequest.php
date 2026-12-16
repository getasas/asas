<?php

namespace Modules\Verification\Http\Requests;

use App\Http\Requests\Api\ApiMasterRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class VerificationRequest extends ApiMasterRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'type'   => ['required', 'in:phone,email', 'between:1,255'],
            'target' => ['required', 'string', 'between:1,255'],
            'token'  => ['required', 'string', 'uuid', 'between:1,255'],
            'code'   => ['sometimes', 'string', 'between:1,255'],
        ];
    }
}
