<?php

declare(strict_types=1);

namespace Modules\Geo\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use App\Rules\MediaExists;
use Illuminate\Validation\Rule;
use Modules\Geo\Models\Country;

class CountryRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('country'), Country::class);
        $rule  = $model ? 'sometimes' : 'required';

        $rules = [
            'phone_code'            => [$rule, 'string', 'max:5', Rule::unique('countries', 'phone_code')->ignore($model?->id)],
            'phone_starting_number' => [$rule, 'string', 'max:10'],
            'phone_length'          => [$rule, 'integer', 'between:5,15'],
            'short_name'            => [$rule, 'string', 'max:10'],
            'continent'             => [$rule, Rule::in(['africa', 'europe', 'asia', 'south_america', 'north_america', 'australia'])],
            'is_active'             => ['sometimes', 'boolean'],
            'flag'                  => ['nullable', 'string', new MediaExists(type: 'image', model: $model)],
        ];

        foreach (config('translatable.locales') as $locale) {
            $rules["{$locale}.name"]        = [$rule, 'string', 'max:255'];
            $rules["{$locale}.slug"]        = ['nullable', 'string', 'max:255'];
            $rules["{$locale}.currency"]    = [$rule, 'string', 'max:50'];
            $rules["{$locale}.nationality"] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        $attributes = [
            'phone_code'            => __('Phone Code'),
            'phone_starting_number' => __('Phone Starting Number'),
            'phone_length'          => __('Phone Length'),
            'short_name'            => __('Short Name'),
            'continent'             => __('Continent'),
            'is_active'             => __('Is Active'),
            'flag'                  => __('Flag'),
        ];

        foreach (config('translatable.locales') as $locale) {
            $attributes["{$locale}.name"]        = __('Name (:locale)', ['locale' => $locale]);
            $attributes["{$locale}.slug"]        = __('Slug (:locale)', ['locale' => $locale]);
            $attributes["{$locale}.currency"]    = __('Currency (:locale)', ['locale' => $locale]);
            $attributes["{$locale}.nationality"] = __('Nationality (:locale)', ['locale' => $locale]);
        }

        return $attributes;
    }
}
