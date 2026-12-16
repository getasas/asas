<?php

declare(strict_types=1);

namespace App\Http\Requests\Client\Profile;

use App\Http\Requests\ApiMasterRequest;
use App\Models\User;
use App\Rules\MediaExists;

class UpdateProfileRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $userId = $this->user()->id;
        $user   = User::find($userId);

        return [
            'full_name' => ['sometimes', 'string', 'max:100'],
            # Email and phone change only with a code sent to the new address: POST /profile/contact.
            'email'      => ['prohibited'],
            'phone_code' => ['prohibited'],
            'phone'      => ['prohibited'],
            'gender'     => ['sometimes', 'in:male,female'],
            'birth_date' => ['sometimes', 'date', 'before:today'],
            'locale'     => ['nullable', 'string', 'max:10'],
            'image'      => ['nullable', 'string', new MediaExists(type: 'image', model: $user)],
        ];
    }

    public function messages(): array
    {
        $useContact = __('Change your email or phone through profile/contact: a code is sent to the new address.');

        return ['email.prohibited' => $useContact, 'phone_code.prohibited' => $useContact, 'phone.prohibited' => $useContact];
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
