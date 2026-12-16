<?php

declare(strict_types=1);

namespace Modules\Coupons\Http\Requests;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Closure;
use InvalidArgumentException;
use OverflowException;

/** An amount in major units as a string or a whole number ("12.50", 12), more than zero. Floats are refused. */
final class MoneyRules
{
    public static function positive(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            try {
                $ok = (is_string($value) || is_int($value)) && Money::fromMajor($value, ProjectCurrency::code())->isPositive();
            } catch (InvalidArgumentException|OverflowException) {
                $ok = false;
            }

            if (! $ok) {
                $fail(__('Send :attribute as a positive decimal string, such as "12.50".', ['attribute' => __('Amount')]));
            }
        };
    }
}
