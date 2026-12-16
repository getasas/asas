<?php

declare(strict_types=1);

namespace Modules\Settings\Http\Requests\Admin;

use App\Http\Requests\ApiMasterRequest;

class SettingRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'settings'         => ['required', 'array'],
            'settings.*.key'   => ['required', 'string', 'max:100'],
            'settings.*.value' => ['nullable', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'settings'         => __('Settings'),
            'settings.*.key'   => __('Setting Key'),
            'settings.*.value' => __('Setting Value'),
        ];
    }
}
