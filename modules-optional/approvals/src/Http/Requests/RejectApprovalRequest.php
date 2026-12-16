<?php

declare(strict_types=1);

namespace Modules\Approvals\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RejectApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // rbac.auto on the route decides who may reject
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'reason'            => ['required', 'string', 'max:1000'],
            'rejected_fields'   => ['sometimes', 'array'],
            'rejected_fields.*' => ['string', Rule::in(array_keys($this->route('approval')?->proposed ?? []))],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'reason'            => __('Reason'),
            'rejected_fields'   => __('Rejected fields'),
            'rejected_fields.*' => __('Rejected field'),
        ];
    }
}
