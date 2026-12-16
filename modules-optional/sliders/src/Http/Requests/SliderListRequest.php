<?php

declare(strict_types=1);

namespace Modules\Sliders\Http\Requests;

use App\Http\Requests\ApiMasterRequest;

class SliderListRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'placement' => ['nullable', 'string', 'max:50'],
            'provider_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'placement' => __('Placement'),
            'provider_id' => __('Provider'),
        ];
    }
}
