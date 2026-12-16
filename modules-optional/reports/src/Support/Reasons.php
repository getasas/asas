<?php

declare(strict_types=1);

namespace Modules\Reports\Support;

/** The reasons a report can give: the built-in codes plus the project's `reports.extra_reasons`. Codes are stored, labels are translated. */
final class Reasons
{
    /** @return list<string> */
    public static function codes(): array
    {
        return array_values(array_unique([...self::builtIn(), ...array_keys(self::extra())]));
    }

    /** @return list<array{code: string, label: string}> */
    public static function all(): array
    {
        return array_map(fn (string $code) => ['code' => $code, 'label' => self::label($code)], self::codes());
    }

    public static function label(string $code): string
    {
        return match ($code) {
            'spam'          => __('Spam or advertising'),
            'inappropriate' => __('Inappropriate content'),
            'abusive'       => __('Abusive or hateful'),
            'harassment'    => __('Harassment or threats'),
            'misleading'    => __('False or misleading'),
            'other'         => __('Something else'),
            default         => self::extraLabel($code),
        };
    }

    /** @return list<string> */
    private static function builtIn(): array
    {
        return ['spam', 'inappropriate', 'abusive', 'harassment', 'misleading', 'other'];
    }

    /** @return array<string, array{en?: string, ar?: string}> */
    private static function extra(): array
    {
        return array_filter((array) config('reports.extra_reasons', []), fn ($lines, $code) => is_string($code) && preg_match('/^[a-z0-9_]{1,40}$/', $code) === 1 && is_array($lines), ARRAY_FILTER_USE_BOTH);
    }

    private static function extraLabel(string $code): string
    {
        $lines = self::extra()[$code] ?? [];

        return (string) ($lines[app()->getLocale()] ?? $lines['en'] ?? $code);
    }
}
