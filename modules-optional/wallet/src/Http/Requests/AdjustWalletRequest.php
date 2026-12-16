<?php

declare(strict_types=1);

namespace Modules\Wallet\Http\Requests;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use OverflowException;

/**
 * Exactly one of `amount` (integer, minor units) or `amount_major` (decimal string, e.g. "12.50").
 * Permission is checked by the rbac.auto middleware on the route.
 */
class AdjustWalletRequest extends FormRequest
{
    public const CREDIT = 'credit';

    public const DEBIT = 'debit';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount'       => ['required_without:amount_major', 'prohibits:amount_major', 'integer', 'min:1', 'max:'.Money::MAX],
            'amount_major' => ['required_without:amount', 'string', 'regex:/^\d{1,16}(\.\d{1,3})?$/'],
            'direction'    => ['required', Rule::in([self::CREDIT, self::DEBIT])],
            'reason'       => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'amount'       => __('Amount'),
            'amount_major' => __('Amount'),
            'direction'    => __('Direction'),
            'reason'       => __('Reason'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('amount_major')) {
                return;
            }

            try {
                Money::fromMajor((string) $this->input('amount_major'), ProjectCurrency::code())->assertPositive();
            } catch (InvalidArgumentException|OverflowException) {
                $validator->errors()->add('amount_major', __('The amount is not valid for the wallet currency.'));
            }
        }];
    }

    /** The validated amount in minor units of the given currency. */
    public function minor(string $currency): int
    {
        if ($this->filled('amount_major')) {
            return Money::fromMajor((string) $this->input('amount_major'), $currency)->minor;
        }

        return (int) $this->input('amount');
    }
}
