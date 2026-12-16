<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared\Auth;

use App\Http\Requests\ApiMasterRequest;
use App\Rules\MobileNumber;
use App\Support\Auth\SignInPolicy;
use Modules\Verification\Support\ContactNormalizer;

class RegisterRequest extends ApiMasterRequest
{
    /**
     * A phone is compared and stored as international digits (9665XXXXXXXX), an email trimmed and lowercased.
     * A phone that is not a mobile number of the accepted country is left as typed, so its rule refuses it.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('phone')) && trim($this->input('phone')) !== '') {
            $phoneCode      = is_string($this->input('phone_code')) ? $this->input('phone_code') : null;
            $merge['phone'] = ContactNormalizer::phone($this->input('phone'), $phoneCode) ?? $this->input('phone');
        }

        if (is_string($this->input('email'))) {
            $merge['email'] = SignInPolicy::normalize('email', $this->input('email')) ?: null;
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        $fields    = SignInPolicy::registerFields();
        $phoneCode = is_string($this->input('phone_code')) ? $this->input('phone_code') : null;

        $identity = match (true) {
            $fields === ['phone'] => [
                'email'      => ['nullable', 'email', 'unique:users,email'],
                'phone'      => ['required', 'string', 'max:20', new MobileNumber($phoneCode), 'unique:users,phone'],
                'phone_code' => ['required', 'string', 'max:5'],
            ],
            $fields === ['email', 'phone'] => [
                'email'      => ['required_without:phone', 'nullable', 'email', 'unique:users,email'],
                'phone'      => ['required_without:email', 'nullable', 'string', 'max:20', new MobileNumber($phoneCode), 'unique:users,phone'],
                'phone_code' => ['required_with:phone', 'nullable', 'string', 'max:5'],
            ],
            default => [
                'email'      => ['required', 'email', 'unique:users,email'],
                'phone'      => ['nullable', 'string', 'max:20', new MobileNumber($phoneCode), 'unique:users,phone'],
                'phone_code' => ['nullable', 'string', 'max:5'],
            ],
        };

        return [
            'full_name' => ['required', 'string', 'max:100'],
            ...$identity,
            # Sign-up by code (identity.signup=code) takes no password.
            ...(SignInPolicy::signUpByCode() ? [] : ['password' => ['required', 'string', 'min:8', 'confirmed']]),
            'device_id'    => ['nullable', 'string', 'max:255'],
            'device_token' => ['nullable', 'string', 'max:500'],
            'device_type'  => ['nullable', 'in:ios,android,web'],
        ];
    }

    public function attributes(): array
    {
        return [
            'full_name' => __('Full Name'),
            'email'     => __('Email'),
            'phone'     => __('Phone'),
            'password'  => __('Password'),
        ];
    }
}
