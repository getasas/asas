<?php

declare(strict_types=1);

namespace Modules\Payments\Http\Requests;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;
use OverflowException;

/**
 * Exactly one of `amount` (integer minor units) or `amount_major` (decimal string). The currency is the project's
 * (config project.currency); `currency` may be sent only to say the same (any other is 422). The return URL is never
 * taken from the client.
 */
class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount'       => ['required_without:amount_major', 'prohibits:amount_major', 'integer', 'min:'.(int) config('payments.min_amount', 1), 'max:'.Money::MAX],
            'amount_major' => ['required_without:amount', 'string', 'regex:/^\d{1,16}(\.\d{1,3})?$/'],
            'currency'     => ['nullable', 'string', 'size:3', 'alpha'],
            'description'  => ['nullable', 'string', 'max:200'],
            'save_card'    => ['sometimes', 'boolean'],     // keep the card for later charges (payments.saved-cards = on)
            'consent'      => ['required_if_accepted:save_card', 'boolean'], // the customer agrees to be charged later
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'amount'       => __('Amount'),
            'amount_major' => __('Amount'),
            'currency'     => __('Currency'),
            'description'  => __('Description'),
            'save_card'    => __('Save card'),
            'consent'      => __('Consent to later charges'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->filled('currency') && strtoupper((string) $this->input('currency')) !== ProjectCurrency::code()) {
                $validator->errors()->add('currency', __('Payments are in :currency only.', ['currency' => ProjectCurrency::code()]));

                return;
            }

            try {
                if ($this->money()->minor < (int) config('payments.min_amount', 1)) {
                    $validator->errors()->add('amount_major', __('The amount is too small.'));
                }
            } catch (InvalidArgumentException|OverflowException) {
                $validator->errors()->add('amount_major', __('The amount is not valid for the currency.'));
            }
        }];
    }

    /** The amount in the project currency (never the client's). */
    public function money(): Money
    {
        $currency = ProjectCurrency::code();

        return $this->filled('amount_major')
            ? Money::fromMajor((string) $this->input('amount_major'), $currency)
            : Money::ofMinor((int) $this->input('amount'), $currency);
    }
}
