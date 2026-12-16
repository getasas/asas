<?php

declare(strict_types=1);

namespace App\Http\Requests\Client\Profile;

use App\Http\Requests\ApiMasterRequest;
use App\Rules\MobileNumber;
use Illuminate\Validation\Rule;
use Modules\Verification\Support\ContactNormalizer;

/**
 * Asks to change the email or phone: a code goes to the NEW address. The value is put in its one stored form
 * (email lowercased, phone 9665XXXXXXXX) before the uniqueness check, so another form of a taken address is refused.
 */
class ChangeContactRequest extends ApiMasterRequest
{
    protected function prepareForValidation(): void
    {
        $value = $this->input('value');

        if (! is_string($value)) {
            return;
        }

        $normalized = match ($this->input('type')) {
            'email' => ContactNormalizer::email($value),
            'phone' => ContactNormalizer::phone($value),
            default => null,
        };

        $this->merge(['value' => $normalized ?? $value]);
    }

    public function rules(): array
    {
        $type = $this->input('type') === 'phone' ? 'phone' : 'email';

        return [
            'type'  => ['required', 'string', Rule::in(['email', 'phone'])],
            'value' => [
                'required', 'string', 'max:255',
                $type === 'phone' ? new MobileNumber : 'email:rfc',
                Rule::unique('users', $type)->ignore($this->user()->id),
            ],
        ];
    }

    public function attributes(): array
    {
        return ['value' => $this->input('type') === 'phone' ? __('Phone') : __('Email')];
    }
}
