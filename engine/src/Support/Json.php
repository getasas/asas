<?php

declare(strict_types=1);

namespace Kit\Support;

use Kit\KitException;

final class Json
{
    /** Reads a UTF-8 JSON file (a BOM is ignored). Objects come back as stdClass, lists as arrays. */
    public static function read(string $path): mixed
    {
        if (! is_file($path)) {
            throw new KitException("File not found: $path");
        }

        return self::decode((string) file_get_contents($path));
    }

    /** @throws KitException with the parser's message when the text is not valid JSON */
    public static function decode(string $text): mixed
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        try {
            return json_decode($text, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new KitException('invalid JSON: '.$e->getMessage(), 0, $e);
        }
    }

    /** Pretty JSON for files and --json output: readable Arabic and slashes. */
    public static function encode(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
