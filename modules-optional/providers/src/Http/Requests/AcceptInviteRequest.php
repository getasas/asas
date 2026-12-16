<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AcceptInviteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:200']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'token' => __('Invitation token'),
        ];
    }
}
