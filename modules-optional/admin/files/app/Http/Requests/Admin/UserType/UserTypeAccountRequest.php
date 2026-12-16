<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\UserType;

use App\Http\Requests\ApiMasterRequest;
use App\Models\User;
use App\Rules\MediaExists;
use App\Rules\MobileNumber;
use App\Services\Admin\UserTypeAccountService;
use App\Support\Auth\SignInPolicy;
use App\Support\Auth\UserTypes;
use Illuminate\Validation\Rule;
use Modules\Verification\Support\ContactNormalizer;

/**
 * An account of an extra user type (identity.user-types). The type comes from the route, never from the body.
 * A staff account follows the supervisor's rules (email and role required); an app account follows the app's
 * sign-in fields, like a sign-up.
 */
class UserTypeAccountRequest extends ApiMasterRequest
{
    /** Stored the way sign-in compares it: a phone as international digits, an email trimmed and lowercased. */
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
        $model     = getModel($this->route('account'), User::class);
        $required  = $model ? 'sometimes' : 'required';
        $staff     = UserTypes::createdBy(UserTypeAccountService::type()) === UserTypes::STAFF;
        $phoneCode = is_string($this->input('phone_code')) ? $this->input('phone_code') : null;

        $email  = ['email', 'max:255', Rule::unique('users', 'email')->ignore($model?->id)];
        $phone  = ['string', 'max:20', Rule::unique('users', 'phone')->ignore($model?->id)];
        $fields = $staff ? ['email'] : SignInPolicy::registerFields();

        if (! $staff) {
            $phone[] = new MobileNumber($phoneCode);
        }

        return [
            'full_name' => [$required, 'string', 'max:255'],
            'email'     => match (true) {
                $fields === ['email']          => [$required, ...$email],
                $fields === ['email', 'phone'] => [$model ? 'sometimes' : 'required_without:phone', 'nullable', ...$email],
                default                        => ['nullable', ...$email],
            },
            'phone' => match (true) {
                $fields === ['phone']          => [$required, ...$phone],
                $fields === ['email', 'phone'] => [$model ? 'sometimes' : 'required_without:email', 'nullable', ...$phone],
                default                        => ['nullable', ...$phone],
            },
            'phone_code' => [$staff ? 'nullable' : 'required_with:phone', 'nullable', 'string', 'max:5'],
            'password'   => [Rule::requiredIf(is_null($model) && ($staff ? SignInPolicy::adminPasswordLogin() : ! SignInPolicy::signUpByCode())), 'nullable', 'string', 'min:8'],
            'is_active'  => ['sometimes', 'boolean'],
            'role_id'    => $staff ? [$required, 'exists:roles,id'] : ['prohibited'],
            'image'      => ['nullable', 'string', new MediaExists(type: 'image', model: $model)],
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
