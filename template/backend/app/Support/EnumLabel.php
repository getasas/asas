<?php

declare(strict_types=1);

namespace App\Support;

use BackedEnum;
use Illuminate\Support\Str;

/**
 * Converts backed enum values into human-readable API labels.
 *
 * @package App\Support
 */
final class EnumLabel
{
    /**
     * Resolve a human-readable label for an enum value.
     *
     * @param  mixed  $value  Enum instance or backed value.
     * @param  class-string<BackedEnum>|null  $enum  Enum class for raw values.
     * @return string|null Human-readable label, or null when the value is empty.
     */
    public static function from(mixed $value, ?string $enum = null): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $case = $value instanceof BackedEnum
            ? $value
            : ($enum !== null ? $enum::tryFrom($value) : null);

        if ($case === null) {
            return (string) $value;
        }

        return Str::of($case->name)
            ->replace('_', ' ')
            ->title()
            ->toString();
    }
}
