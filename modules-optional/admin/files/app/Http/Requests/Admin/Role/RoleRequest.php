<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Role;

use App\Http\Requests\ApiMasterRequest;
use App\Models\Role;
use Illuminate\Validation\Rule;

class RoleRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('role'), Role::class);
        $rule  = $model ? 'sometimes' : 'required';

        $rules = [
            'slug'          => [$rule, 'string', 'max:50', Rule::unique('roles', 'slug')->ignore($model?->id)],
            'is_active'     => ['sometimes', 'boolean'],
            'parent_id'     => ['nullable', 'exists:roles,id'],
            'permissions'   => ['nullable', 'array'],
            'permissions.*' => ['exists:permissions,id'],
        ];

        foreach (config('translatable.locales') as $locale) {
            $rules["{$locale}.name"] = [$rule, 'string', 'max:255'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        $attributes = [
            'slug'          => __('Slug'),
            'is_active'     => __('Is Active'),
            'parent_id'     => __('Parent Role'),
            'permissions'   => __('Permissions'),
            'permissions.*' => __('Permission'),
        ];

        foreach (config('translatable.locales') as $locale) {
            $attributes["{$locale}.name"] = __('Name (:locale)', ['locale' => $locale]);
        }

        return $attributes;
    }
}
