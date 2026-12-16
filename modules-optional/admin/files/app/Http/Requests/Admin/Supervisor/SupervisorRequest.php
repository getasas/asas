<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Supervisor;

use App\Http\Requests\ApiMasterRequest;
use App\Models\User;
use App\Rules\MediaExists;
use App\Support\Auth\SignInPolicy;
use Illuminate\Validation\Rule;

class SupervisorRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('supervisor'), User::class);
        $rule  = $model ? 'sometimes' : 'required';

        return [
            'full_name' => [$rule, 'string', 'max:255'],
            'email'     => [$rule, 'email', 'max:255', Rule::unique('users', 'email')->ignore($model?->id)],
            'phone'     => ['nullable', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($model?->id)],
            'password'  => [Rule::requiredIf(is_null($model) && SignInPolicy::adminPasswordLogin()), 'nullable', 'string', 'min:8'],
            'is_active' => ['sometimes', 'boolean'],
            'role_id'   => [$rule, 'exists:roles,id'],
            'image'     => ['nullable', 'string', new MediaExists(type: 'image', model: $model)],
        ];
    }

    public function attributes(): array
    {
        return [
            'full_name' => __('Full Name'),
            'email'     => __('Email'),
            'phone'     => __('Phone'),
            'password'  => __('Password'),
            'is_active' => __('Is Active'),
            'role_id'   => __('Role'),
            'image'     => __('Image'),
        ];
    }
}
