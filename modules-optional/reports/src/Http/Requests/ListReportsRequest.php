<?php

declare(strict_types=1);

namespace Modules\Reports\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Modules\Reports\Models\Report;

/** The admin queue filters. */
class ListReportsRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'status'           => ['sometimes', 'string', Rule::in([Report::OPEN, Report::DISMISSED, Report::ACTIONED])],
            'reason'           => ['sometimes', 'string', 'max:40'],
            'target_type'      => ['sometimes', 'string', 'max:40'],
            'target_id'        => ['sometimes', 'integer', 'min:1'],
            'reporter_id'      => ['sometimes', 'integer', 'min:1'],
            'reported_user_id' => ['sometimes', 'integer', 'min:1'],
            'per_page'         => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'status'           => __('Status'),
            'reason'           => __('Reason'),
            'target_type'      => __('Item type'),
            'target_id'        => __('Item'),
            'reporter_id'      => __('Reporter'),
            'reported_user_id' => __('Reported user'),
            'per_page'         => __('Items per page'),
        ];
    }
}
