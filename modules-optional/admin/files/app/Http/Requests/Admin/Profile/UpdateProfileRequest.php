<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Profile;

use App\Http\Requests\ApiMasterRequest;
use App\Rules\MediaExists;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $user   = $this->user();
        $userId = $user->id;

        return [
            'full_name'  => ['sometimes', 'string', 'max:100'],
            'email'      => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($userId)],
            'phone'      => ['sometimes', 'string', 'max:20'],
            'phone_code' => ['nullable', 'string', 'max:5'],
            'gender'     => ['sometimes', 'in:male,female'],
            'birth_date' => ['nullable', 'date'],
            'locale'     => ['nullable', 'string', 'max:10'],
            'image'      => ['nullable', 'string', new MediaExists(type: 'image', model: $user)],
        ];
    }

    public function attributes(): array
    {
        return [
            'full_name' => __('Full Name'),
            'email'     => __('Email'),
            'phone'     => __('Phone'),
            'image'     => __('Image'),
        ];
    }
}
