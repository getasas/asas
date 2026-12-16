<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Modules\GeoDistrict\Models\District;

class DistrictRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('district'), District::class);
        $rule  = $model ? 'sometimes' : 'required';

        $rules = [
            'city_id'    => [$rule, 'exists:cities,id'],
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
            'city_id'    => __('City'),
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
