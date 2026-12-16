<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Translation\PotentiallyTranslatedString;

class PhoneValidationRule implements ValidationRule
{
    public function __construct(protected $user = null) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_null($value)) {
            return;
        }

        $phoneCode = request()->input('phone_code');
        $userType  = request()->user_type ?? 'client';

        $exists = DB::table('users')
            ->where('phone', $value)
            ->where('phone_code', $phoneCode)
            ->where('user_type', $userType)
            ->whereNot('id', $this->user?->id)
            ->exists();

        if ($exists) {
            $fail(__('The :attribute has already been taken for this phone code and user type.'));
        }
    }
}
