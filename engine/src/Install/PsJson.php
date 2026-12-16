<?php

declare(strict_types=1);

namespace Kit\Install;

/**
 * JSON laid out as Windows PowerShell 5.1 `ConvertTo-Json` writes it, so kit.profile.json is the same file whichever
 * engine made the project: CRLF, `"key":  value` with two spaces, a nested block indented 4 past the column where its
 * key's value starts, an empty list or object on three lines, `< > & '` written as \u00XX, other text as it is.
 * Objects are stdClass or string-keyed arrays (kept in order); lists are arrays with keys 0..n-1.
 */
final class PsJson
{
    public static function encode(mixed $value, int $pad = 0): string
    {
        if ($value instanceof \stdClass) {
            return self::object(get_object_vars($value), $pad);
        }
        if (is_array($value)) {
            return array_is_list($value) && $value !== [] ? self::list($value, $pad) : ($value === [] ? self::emptyBlock('[', ']', $pad) : self::object($value, $pad));
        }

        return match (true) {
            $value === null => 'null',
            $value === true => 'true',
            $value === false => 'false',
            is_int($value) => (string) $value,
            is_float($value) => rtrim(rtrim(sprintf('%.15F', $value), '0'), '.'),
            default => self::string((string) $value),
        };
    }

    public static function string(string $s): string
    {
        $out = '"';
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $c = $s[$i];
            $o = ord($c);
            $out .= match (true) {
                $c === '"' => '\\"',
                $c === '\\' => '\\\\',
                $c === "\x08" => '\\b',
                $c === "\f" => '\\f',
                $c === "\n" => '\\n',
                $c === "\r" => '\\r',
                $c === "\t" => '\\t',
                $o < 0x20, $c === '<', $c === '>', $c === '&', $c === "'" => sprintf('\\u%04x', $o),
                default => $c,
            };
        }

        return $out.'"';
    }

    /** @param array<string,mixed> $props */
    private static function object(array $props, int $pad): string
    {
        if ($props === []) {
            return self::emptyBlock('{', '}', $pad);
        }
        $inner = str_repeat(' ', $pad + 4);
        $items = [];
        foreach ($props as $key => $v) {
            $head = self::string((string) $key).':  ';
            $items[] = $inner.$head.self::encode($v, $pad + 4 + mb_strlen($head));
        }

        return "{\r\n".implode(",\r\n", $items)."\r\n".str_repeat(' ', $pad).'}';
    }

    /** @param list<mixed> $list */
    private static function list(array $list, int $pad): string
    {
        $inner = str_repeat(' ', $pad + 4);

        return "[\r\n".implode(",\r\n", array_map(fn ($v) => $inner.self::encode($v, $pad + 4), $list))."\r\n".str_repeat(' ', $pad).']';
    }

    private static function emptyBlock(string $open, string $close, int $pad): string
    {
        return $open."\r\n\r\n".str_repeat(' ', $pad).$close;
    }
}
