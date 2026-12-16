<?php

declare(strict_types=1);

namespace Modules\Reports\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Modules\Reports\Support\Reasons;

class StoreReportRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        // `type` is not checked against the registry here: an unknown type is the same 404 as a hidden item.
        return [
            'type'   => ['required', 'string', 'regex:/^[a-z0-9_]{1,40}$/'],
            'id'     => ['required', 'integer', 'min:1', 'max:999999999999999999'],
            'reason' => ['required', 'string', Rule::in(Reasons::codes())],
            'note'   => ['sometimes', 'nullable', 'string', 'max:'.(int) config('reports.note_max', 1000)],
        ];
    }

    public function attributes(): array
    {
        return [
            'type'   => __('Item type'),
            'id'     => __('Item'),
            'reason' => __('Reason'),
            'note'   => __('Note'),
        ];
    }
}
