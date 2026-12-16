<?php

declare(strict_types=1);

namespace Modules\Coupons\Support;

/** A typed code, as it is stored and compared: trimmed, Arabic-Indic digits read as Latin ones, upper case. */
final class Code
{
    /** Letters of any language, digits, "-" and "_". */
    public const PATTERN = '/^[\p{L}\p{M}\p{N}_-]{3,40}$/u';

    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function normalize(string $code): string
    {
        return mb_strtoupper(strtr(trim($code), self::DIGITS));
    }
}
