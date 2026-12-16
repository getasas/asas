<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Base form request for all API requests.
 *
 * - Always authorized (authorization handled by middleware/RBAC)
 * - Returns validation errors in the standard json() envelope
 * - All entity requests extend this
 *
 * @package App\Http\Requests
 */
class ApiMasterRequest extends FormRequest
{
    /**
     * Always authorized — RBAC middleware handles authorization.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Return validation errors in the standard {status, message, data} format.
     *
     * @throws HttpResponseException
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            json($validator->messages()->first(), status: 'fail', headerStatus: 422)
        );
    }
}
