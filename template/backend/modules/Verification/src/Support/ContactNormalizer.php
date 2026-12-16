<?php

declare(strict_types=1);

namespace Modules\Verification\Support;

/**
 * The one form an email or a phone is stored, compared and sent to, so one person is one address.
 */
final class ContactNormalizer
{
    /** Trimmed and lowercased. */
    public static function email(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    /**
     * International digits without the plus ("966512345678"): the country code and the national number, the one
     * stored form of a number. Null when the value is not a mobile number of an accepted country
     * (verification.phone, see PhoneRules). With the default (Saudi Arabia only) it accepts "+966 51 234 5678",
     * "00966512345678", "966512345678", "0512345678" and "512345678", as always.
     *
     * - A number that starts with an accepted country code and is a mobile number of that country carries it
     *   ("+971 50 123 4567"); so does the same number written with 00 or without the plus. The longest code wins.
     * - A number with no country code ("050 123 4567") is read as the first accepted country's.
     * - A country code given beside it ($phoneCode) must be an accepted one, and the number must belong to it.
     * - One leading trunk 0 of a national number is dropped. Anything else gives null.
     */
    public static function phone(?string $value, ?string $phoneCode = null): ?string
    {
        $hint = preg_replace('/\D/', '', (string) $phoneCode) ?? '';

        if ($hint !== '' && ! in_array($hint, PhoneRules::countries(), true)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', (string) $value) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        foreach (PhoneRules::longestFirst() as $code) {
            if (($hint === '' || $hint === $code) && str_starts_with($digits, $code) && preg_match(PhoneRules::pattern($code), substr($digits, strlen($code)))) {
                return $digits;
            }
        }

        $country  = $hint !== '' ? $hint : PhoneRules::default();
        $national = str_starts_with($digits, '0') ? substr($digits, 1) : $digits;

        return preg_match(PhoneRules::pattern($country), $national) ? $country.$national : null;
    }

    /** The value for a verification type, or null when it is not valid. */
    public static function target(string $type, ?string $value, ?string $phoneCode = null): ?string
    {
        if ($type === 'phone') {
            return self::phone($value, $phoneCode);
        }

        $email = self::email($value);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
