<?php

declare(strict_types=1);

namespace Kit\Brd;

use Kit\KitException;

/**
 * The form in which a quote and the BRD text are compared (port of ConvertTo-QuoteForm, tools/check-quotes.ps1):
 * NFKC, lowercase, diacritics and tatweel and bidi marks removed, Arabic alef forms to bare alef, alef maqsura to ya,
 * ta marbuta to ha, Arabic-Indic digits to 0-9, every run of punctuation and spaces to one space. Words stay whole.
 */
final class QuoteForm
{
    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function of(string $s): string
    {
        $s = Utf8::clean($s);
        $n = \Normalizer::normalize($s, \Normalizer::FORM_KC);
        $s = mb_convert_case($n === false ? $s : $n, MB_CASE_LOWER_SIMPLE, 'UTF-8');
        $s = self::replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $s);
        $s = self::replace('/[\x{0622}\x{0623}\x{0625}\x{0671}]/u', "\u{0627}", $s);
        $s = str_replace(["\u{0649}", "\u{0629}"], ["\u{064A}", "\u{0647}"], $s);
        $s = strtr($s, self::DIGITS);
        // A character outside the basic plane is two surrogates to .NET, never a letter: it separates words here too.
        // Two steps with no repeated group: a repeated group runs out of stack on a long run of such characters.
        $s = self::replace('/[\x{10000}-\x{10FFFF}]/u', ' ', $s);
        $s = self::replace('/[^\p{L}\p{N}]+/u', ' ', $s);

        return trim($s, ' ');
    }

    /** preg_replace that never turns a failed run into an empty text. */
    private static function replace(string $pattern, string $to, string $s): string
    {
        $out = preg_replace($pattern, $to, $s);
        if ($out === null) {
            throw new KitException('Could not make the quote form of the text: '.preg_last_error_msg());
        }

        return $out;
    }

    /** @return int words of a text already in quote form */
    public static function words(string $form): int
    {
        return $form === '' ? 0 : substr_count($form, ' ') + 1;
    }
}
