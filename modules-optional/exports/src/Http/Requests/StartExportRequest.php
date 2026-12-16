<?php

declare(strict_types=1);

namespace Modules\Exports\Http\Requests;

use App\Http\Requests\ApiMasterRequest;

/** `filters` is checked against the chosen list's own rules in ExportService. */
class StartExportRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'list'    => ['required', 'string', 'max:100'],
            'format'  => ['sometimes', 'in:xlsx,csv'],
            'filters' => ['sometimes', 'array'],
        ];
    }

    public function attributes(): array
    {
        return [
            'list'    => __('List'),
            'format'  => __('File type'),
            'filters' => __('Filters'),
        ];
    }
}
