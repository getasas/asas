<?php

declare(strict_types=1);

namespace Modules\Ledger\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * The two named rounding rules of the kit (council 2026-12-09-foundation-build). An entry that used one
 * records its name in ledger_entries.rule, so a later change of rule never re-states past records.
 *
 * - rate_part_half_up : a rate-based part (commission, VAT) is rounded half-up to the minor unit; the other
 *                       party gets the total minus that part, so the parts always add up to the total.
 * - remainder_to_first: an equal split (instalments) gives every part the same amount and the whole
 *                       remainder to the first part.
 *
 * Neither is an install option. When a gateway reports the split it made, record the gateway's figures.
 */
final class Rounding
{
    public const RATE_PART_HALF_UP = 'rate_part_half_up';

    public const REMAINDER_TO_FIRST = 'remainder_to_first';

    /**
     * $minor x $percent / 100, rounded half-up (away from zero on .5) to a whole minor unit.
     * $percent is a decimal string such as "15" or "12.5"; floats are refused on purpose.
     */
    public static function percentOf(int $minor, string $percent): int
    {
        return BigDecimal::of($minor)
            ->multipliedBy(self::percent($percent))
            ->dividedBy(100, 0, RoundingMode::HalfUp)
            ->toInt();
    }

    /** A rate as a checked decimal: 0 to 100, plain digits, at most 4 decimals. */
    public static function percent(string $percent): BigDecimal
    {
        if (preg_match('/^\d{1,3}(\.\d{1,4})?$/', $percent) !== 1) {
            throw new InvalidArgumentException("Rate [{$percent}] must be a decimal string such as \"15\" or \"12.5\".");
        }

        $rate = BigDecimal::of($percent);

        if ($rate->isGreaterThan(100)) {
            throw new InvalidArgumentException("Rate [{$percent}] is above 100.");
        }

        return $rate;
    }
}
