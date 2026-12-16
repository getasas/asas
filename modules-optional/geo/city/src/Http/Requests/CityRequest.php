<?php

declare(strict_types=1);

namespace Modules\GeoCity\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use App\Support\Modules\ModelRelations;
use Illuminate\Validation\Rule;
use Modules\GeoCity\Models\City;

class CityRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('city'), City::class);
        $rule  = $model ? 'sometimes' : 'required';

        $rules = [
            'country_id' => [$rule, 'exists:countries,id'],
            'lat'        => ['nullable', 'numeric', 'between:-90,90'],
            'lng'        => ['nullable', 'numeric', 'between:-180,180'],
            'is_active'  => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ];

        # Only with the geo-region link: the region must be in the city's country.
        if (ModelRelations::has(City::class, 'region')) {
            $rules['region_id'] = ['nullable', Rule::exists('regions', 'id')->where('country_id', $this->input('country_id', $model?->country_id))];
        }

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
            'region_id'  => __('Region'),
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
