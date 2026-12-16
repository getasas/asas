<?php

declare(strict_types=1);

namespace Modules\Shipping\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Modules\Shipping\Models\ShippingZone;

class ShippingZoneRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('shipping_zone'), ShippingZone::class);
        $rule  = $model ? 'sometimes' : 'required';

        $rules = [
            'country_id'            => [$rule, 'exists:countries,id'],
            'shipping_cost'         => [$rule, 'numeric', 'min:0'],
            'delivery_eta_min_days' => [$rule, 'integer', 'min:0'],
            'delivery_eta_max_days' => [$rule, 'integer', 'min:0'],
            'is_active'             => ['sometimes', 'boolean'],
            # Cities of the zone's country only
            'city_ids'   => ['sometimes', 'array'],
            'city_ids.*' => ['integer', Rule::exists('cities', 'id')->where('country_id', $this->input('country_id', $model?->country_id))],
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
            'country_id'            => __('Country'),
            'shipping_cost'         => __('Shipping Cost'),
            'delivery_eta_min_days' => __('Min Delivery Days'),
            'delivery_eta_max_days' => __('Max Delivery Days'),
            'is_active'             => __('Is Active'),
            'city_ids'              => __('Cities'),
        ];

        foreach (config('translatable.locales') as $locale) {
            $attributes["{$locale}.name"] = __('Name (:locale)', ['locale' => $locale]);
            $attributes["{$locale}.slug"] = __('Slug (:locale)', ['locale' => $locale]);
        }

        return $attributes;
    }
}
