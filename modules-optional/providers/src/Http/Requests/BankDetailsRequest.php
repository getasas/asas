<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BankDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'iban'         => ['required', 'string', 'regex:/^SA\d{2}[A-Z0-9]{20}$/'], // Saudi IBAN: 24 characters (SA, 2 check digits, 20)
            'account_name' => ['required', 'string', 'max:255'],
            'bank_name'    => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('iban'))) {
            $this->merge(['iban' => strtoupper(preg_replace('/\s+/', '', $this->input('iban')))]);
        }
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'iban'         => __('IBAN'),
            'account_name' => __('Account holder name'),
            'bank_name'    => __('Bank name'),
        ];
    }
}
