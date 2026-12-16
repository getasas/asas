<?php

declare(strict_types=1);

namespace Modules\Ledger\Support;

use App\Support\Money;
use InvalidArgumentException;

/**
 * Splits an amount without losing or inventing a minor unit. Each method names the rule it applies
 * (see Rounding); store that name with the entry that uses the result.
 */
final class Allocator
{
    /**
     * Rule rate_part_half_up. The rate-based part (for example a 15% commission) is rounded half-up;
     * the rest goes to the other party (the provider). part + rest === total, always.
     *
     * @return array{part: Money, rest: Money}
     */
    public static function ratePart(Money $total, string $percent): array
    {
        $part = Rounding::percentOf($total->minor, $percent);

        return [
            'part' => Money::ofMinor($part, $total->currency),
            'rest' => Money::ofMinor($total->minor - $part, $total->currency),
        ];
    }

    /**
     * Rule remainder_to_first. Equal parts; the whole remainder goes to the first part.
     * 100 in 3 parts is 34, 33, 33; 101 in 3 parts is 35, 33, 33.
     *
     * @return list<Money>
     */
    public static function equal(Money $total, int $parts): array
    {
        if ($parts < 1) {
            throw new InvalidArgumentException('Parts must be at least 1.');
        }

        $base      = intdiv($total->minor, $parts);
        $remainder = $total->minor - $base * $parts;

        $result = [];

        for ($i = 0; $i < $parts; $i++) {
            $result[] = Money::ofMinor($i === 0 ? $base + $remainder : $base, $total->currency);
        }

        return $result;
    }
}
