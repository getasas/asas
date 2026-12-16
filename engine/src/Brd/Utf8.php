<?php

declare(strict_types=1);

namespace Kit\Brd;

use Kit\KitException;

/** Reads a text file as UTF-8 the way [IO.File]::ReadAllText($path, UTF8) does. */
final class Utf8
{
    /**
     * The file's text as valid UTF-8: a UTF-8 or UTF-16 byte order mark is honoured and dropped, and a byte that is
     * not UTF-8 becomes U+FFFD (so the Unicode regular expressions that follow never fail on it).
     */
    public static function read(string $path): string
    {
        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            throw new KitException("Cannot read: $path");
        }

        return self::clean($bytes);
    }

    public static function clean(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        } elseif (str_starts_with($bytes, "\xFF\xFE")) {
            $bytes = mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($bytes, "\xFE\xFF")) {
            $bytes = mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
        }
        if (mb_check_encoding($bytes, 'UTF-8')) {
            return $bytes;
        }
        $old = mb_substitute_character();
        mb_substitute_character(0xFFFD);
        try {
            return mb_scrub($bytes, 'UTF-8');
        } finally {
            mb_substitute_character($old);
        }
    }

    /** .NET TrimEnd(): Unicode white space off the end. */
    public static function trimEnd(string $s): string
    {
        return (string) preg_replace('/[\s\p{Z}\x{85}]+\z/u', '', $s);
    }
}
