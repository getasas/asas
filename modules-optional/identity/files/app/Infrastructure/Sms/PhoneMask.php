<?php

declare(strict_types=1);

namespace App\Infrastructure\Sms;

final class PhoneMask
{
    /** Keep the first 4 and last 2 characters: +9665*****78. */
    public static function mask(string $phone): string
    {
        $phone = trim($phone);
        $len   = strlen($phone);

        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($phone, 0, 4).str_repeat('*', $len - 6).substr($phone, -2);
    }
}
