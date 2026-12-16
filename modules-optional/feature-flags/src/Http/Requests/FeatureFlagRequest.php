<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Modules\FeatureFlags\Models\FeatureFlag;

class FeatureFlagRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('id') ?? $this->route('feature_flag'), FeatureFlag::class);
        $rule  = $model ? 'sometimes' : 'required';

        return [
            'key'             => [$rule, 'string', 'max:100', Rule::unique('feature_flags', 'key')->ignore($model?->id)],
            'is_enabled'      => ['sometimes', 'boolean'],
            'targeting_rules' => ['nullable', 'array'],
            'description'     => ['nullable', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'key'             => __('Key'),
            'is_enabled'      => __('Is Enabled'),
            'targeting_rules' => __('Targeting Rules'),
            'description'     => __('Description'),
        ];
    }
}
