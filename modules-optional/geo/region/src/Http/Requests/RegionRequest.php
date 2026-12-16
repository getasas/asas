<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Modules\GeoRegion\Models\Region;

class RegionRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('region'), Region::class);
        $rule  = $model ? 'sometimes' : 'required';

        $rules = [
            'country_id' => [$rule, 'exists:countries,id'],
            'lat'        => ['nullable', 'numeric', 'between:-90,90'],
            'lng'        => ['nullable', 'numeric', 'between:-180,180'],
            'is_active'  => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ];

        foreach (config('translatable.locales') as $locale) {
            $rules["{$locale}.name"] = [$rule, 'string', 'max:255'];
            $rules["{$locale}.slug"] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        $attributes = [
            'country_id' => __('Country'),
            'lat'        => __('Latitude'),
            'lng'        => __('Longitude'),
            'is_active'  => __('Is Active'),
            'sort_order' => __('Sort Order'),
        ];

        foreach (config('translatable.locales') as $locale) {
            $attributes["{$locale}.name"] = __('Name (:locale)', ['locale' => $locale]);
            $attributes["{$locale}.slug"] = __('Slug (:locale)', ['locale' => $locale]);
        }

        return $attributes;
    }
}
