<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Verification\Support\ContactNormalizer;

/**
 * A mobile number of an accepted country (config verification.phone, option identity.phone-countries; Saudi Arabia
 * by default), in any usual form. A country code sent beside it must be an accepted one and the number its own.
 */
class MobileNumber implements ValidationRule
{
    public function __construct(private readonly ?string $phoneCode = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ContactNormalizer::phone($value, $this->phoneCode) === null) {
            $fail(__('The :attribute must be a valid mobile number.'));
        }
    }
}
