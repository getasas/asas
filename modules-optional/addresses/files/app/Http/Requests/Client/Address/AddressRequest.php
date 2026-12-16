<?php

declare(strict_types=1);

namespace App\Http\Requests\Client\Address;

use App\Http\Requests\ApiMasterRequest;
use App\Models\Address;

class AddressRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('address'), Address::class);
        $rule  = $model ? 'sometimes' : 'required';

        return [
            'name'            => [$rule, 'string', 'max:100'],
            'address'         => [$rule, 'string', 'max:500'],
            'lat'             => ['nullable', 'numeric', 'between:-90,90'],
            'lng'             => ['nullable', 'numeric', 'between:-180,180'],
            'phone'           => ['nullable', 'string', 'max:20'],
            'phone_code'      => ['nullable', 'string', 'max:5'],
            'street_name'     => ['nullable', 'string', 'max:255'],
            'building_number' => ['nullable', 'string', 'max:50'],
            'notes'           => ['nullable', 'string', 'max:500'],
            'is_default'      => ['sometimes', 'boolean'],
        ] + $this->geoRules($rule);
    }

    /**
     * One field per installed geo level (country_id, region_id, city_id, district_id); the country is required.
     *
     * @return array<string, array<int, string>>
     */
    private function geoRules(string $rule): array
    {
        $rules = [];

        foreach (Address::geoRelations() as $level) {
            $table                = (new Address)->{$level}()->getRelated()->getTable();
            $rules["{$level}_id"] = [$level === 'country' ? $rule : 'nullable', "exists:{$table},id"];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'name'            => __('Name'),
            'address'         => __('Address'),
            'country_id'      => __('Country'),
            'region_id'       => __('Region'),
            'city_id'         => __('City'),
            'district_id'     => __('District'),
            'lat'             => __('Latitude'),
            'lng'             => __('Longitude'),
            'phone'           => __('Phone'),
            'phone_code'      => __('Phone code'),
            'street_name'     => __('Street name'),
            'building_number' => __('Building number'),
            'notes'           => __('Notes'),
            'is_default'      => __('Default'),
        ];
    }
}
