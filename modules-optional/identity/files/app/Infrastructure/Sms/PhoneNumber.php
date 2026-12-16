<?php

declare(strict_types=1);

namespace App\Infrastructure\Sms;

/**
 * The one place that turns a stored or typed number into the international form every SMS driver receives.
 */
final class PhoneNumber
{
    /**
     * "+<country><national>". The country code is the user's own (users.phone_code) when known, else the default one.
     *
     * - "+..." and "00..." are already international and are kept as they are.
     * - Digits that already start with the country code and have a plausible length ("966512345678", which is how
     *   identity stores a number registered as "+966512345678") are kept: the code is never added twice.
     * - Anything else is national: one leading 0 is dropped and the code goes in front ("0512345678").
     *
     * Without any country code the digits are returned as they are (with "+" only when it was written).
     */
    public static function international(string $number, ?string $phoneCode = null, ?string $defaultCode = null): string
    {
        $trimmed = trim($number);
        $digits  = preg_replace('/\D/', '', $trimmed) ?? '';

        if (str_starts_with($trimmed, '+')) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }

        $code = preg_replace('/\D/', '', (string) ($phoneCode ?: $defaultCode ?? config('sms.default_country_code', '966'))) ?? '';

        if ($code === '') {
            return $digits;
        }

        if (str_starts_with($digits, $code) && self::plausibleLength(strlen($digits) - strlen($code), strlen($digits))) {
            return '+'.$digits;
        }

        return '+'.$code.(str_starts_with($digits, '0') ? substr($digits, 1) : $digits);
    }

    /** A national part of 7 to 12 digits and at most 15 digits in all (E.164). */
    private static function plausibleLength(int $national, int $total): bool
    {
        return $national >= 7 && $national <= 12 && $total <= 15;
    }
}
