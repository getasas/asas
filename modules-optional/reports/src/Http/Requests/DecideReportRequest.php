<?php

declare(strict_types=1);

namespace Modules\Reports\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Modules\Reports\Models\Report;

class DecideReportRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'decision'     => ['required', 'string', Rule::in([Report::DISMISSED, Report::ACTIONED])],
            'note'         => ['sometimes', 'nullable', 'string', 'max:1000'],
            'hide_content' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'decision'     => __('Decision'),
            'note'         => __('Note'),
            'hide_content' => __('Hide the content'),
        ];
    }
}
