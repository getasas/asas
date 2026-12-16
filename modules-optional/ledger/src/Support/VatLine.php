<?php

declare(strict_types=1);

namespace Modules\Ledger\Support;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use OverflowException;

/**
 * One invoice line: net, VAT and gross, in minor units. VAT is rounded half-up on each line (rule
 * rate_part_half_up); an invoice total is the sum of its lines, never VAT recomputed on the total
 * (lead, 2026-12-09). Matches the per-line VAT fields of a ZATCA invoice.
 */
final class VatLine
{
    private function __construct(
        public readonly Money $net,
        public readonly Money $vat,
        public readonly Money $gross,
        public readonly string $rate,
    ) {}

    /** Price before VAT: VAT = net x rate, rounded half-up. A quantity multiplies the unit price first. */
    public static function fromNet(Money $unitNet, string $rate, int $quantity = 1): self
    {
        $net = Money::ofMinor(self::times($unitNet->minor, $quantity), $unitNet->currency);
        $vat = Money::ofMinor(Rounding::percentOf($net->minor, $rate), $net->currency);

        return new self($net, $vat, $net->add($vat), $rate);
    }

    /** Price including VAT: VAT = gross x rate / (100 + rate), rounded half-up; net is the rest. */
    public static function fromGross(Money $unitGross, string $rate, int $quantity = 1): self
    {
        $gross = Money::ofMinor(self::times($unitGross->minor, $quantity), $unitGross->currency);
        $r     = Rounding::percent($rate);

        $vat = BigDecimal::of($gross->minor)
            ->multipliedBy($r)
            ->dividedBy($r->plus(100), 0, RoundingMode::HalfUp)
            ->toInt();

        $vatMoney = Money::ofMinor($vat, $gross->currency);

        return new self($gross->subtract($vatMoney), $vatMoney, $gross, $rate);
    }

    /**
     * Invoice totals: the sum of the lines' net, VAT and gross.
     *
     * @param  list<self>  $lines
     * @return array{net: Money, vat: Money, gross: Money}
     */
    public static function total(array $lines): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('An invoice needs at least one line.');
        }

        $first  = array_shift($lines);
        $totals = ['net' => $first->net, 'vat' => $first->vat, 'gross' => $first->gross];

        foreach ($lines as $line) {
            $totals['net']   = $totals['net']->add($line->net);
            $totals['vat']   = $totals['vat']->add($line->vat);
            $totals['gross'] = $totals['gross']->add($line->gross);
        }

        return $totals;
    }

    private static function times(int $minor, int $quantity): int
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Quantity must be at least 1.');
        }

        $result = $minor * $quantity;

        if (! is_int($result)) {
            throw new OverflowException('Line amount is out of range.');
        }

        return $result;
    }
}
