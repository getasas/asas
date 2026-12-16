<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Providers\Models\ProviderMember;

class InviteMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'role'  => ['required', Rule::in([ProviderMember::MANAGER, ProviderMember::STAFF])],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:30', 'prohibits:email'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:255', 'prohibits:phone'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'role' => __('Role'),
        ];
    }
}
