<?php

declare(strict_types=1);

namespace Modules\Settings\Http\Requests\Client;

use App\Http\Requests\ApiMasterRequest;

class UpdateSettingRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $locales = implode(',', config('app.locales', ['ar', 'en']));

        return [
            'allow_notifications' => ['sometimes', 'boolean'],
            'locale'              => ['sometimes', 'string', "in:{$locales}"],
        ];
    }

    public function attributes(): array
    {
        return [
            'allow_notifications' => __('Allow Notifications'),
            'locale'              => __('Language'),
        ];
    }
}
