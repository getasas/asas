<?php

declare(strict_types=1);

namespace Modules\Verification\Support;

use Closure;

/**
 * Which countries' mobile numbers the app accepts, and what a national mobile number looks like in each.
 *
 * - `verification.phone.countries` is the ordered list of accepted country codes (option `identity.phone-countries`,
 *   default `966`). The first one is the default: a number written without a country code is read as its.
 * - `verification.phone.rules` holds the national mobile pattern (digits without the trunk 0) of each country the
 *   kit has a rule for. A code with no rule is not accepted, whatever the list says: there is no generic fallback.
 * - A project may replace the rules (for example from its own country table) with {@see resolveUsing()}.
 *
 * The geo module is not read here: identity works without it, and its `phone_length` has no pattern of mobile prefixes.
 */
final class PhoneRules
{
    private const FALLBACK = '966';

    private static ?Closure $resolver = null;

    /** @param  (Closure(): array<string, string>)|null  $resolver  returns code => pattern; null puts the config back */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** @return array<string, string> country code => pattern of the national mobile number, for every known country */
    public static function rules(): array
    {
        $rules = self::$resolver ? (self::$resolver)() : (array) config('verification.phone.rules', []);

        return array_filter($rules, fn ($pattern, $code) => is_string($pattern) && $pattern !== '' && preg_match('/^\d{1,4}$/', (string) $code) === 1, ARRAY_FILTER_USE_BOTH);
    }

    /** @return list<string> the accepted country codes, in the configured order, only those that have a rule */
    public static function countries(): array
    {
        $rules = self::rules();
        $list  = config('verification.phone.countries', [self::FALLBACK]);
        $list  = is_string($list) ? explode(',', $list) : (array) $list;
        $out   = [];

        foreach ($list as $code) {
            $code = preg_replace('/\D/', '', (string) $code) ?? '';

            if ($code !== '' && isset($rules[$code]) && ! in_array($code, $out, true)) {
                $out[] = $code;
            }
        }

        return $out !== [] ? $out : [isset($rules[self::FALLBACK]) ? self::FALLBACK : (string) (array_key_first($rules) ?? self::FALLBACK)];
    }

    /** The country a number without a country code belongs to: the first of the list. */
    public static function default(): string
    {
        return self::countries()[0];
    }

    public static function pattern(string $code): string
    {
        return self::rules()[$code] ?? '/(?!)/';
    }

    /** The accepted country codes, longest first (so `20` never hides a longer code that starts the same). */
    public static function longestFirst(): array
    {
        $codes = self::countries();
        usort($codes, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return $codes;
    }

    /** The country of a stored number (international digits), or null when none of the accepted countries fits. */
    public static function countryOf(string $stored): ?string
    {
        foreach (self::longestFirst() as $code) {
            if (str_starts_with($stored, $code) && preg_match(self::pattern($code), substr($stored, strlen($code))) === 1) {
                return $code;
            }
        }

        return null;
    }
}
