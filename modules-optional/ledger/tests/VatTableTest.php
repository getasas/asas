<?php

declare(strict_types=1);

namespace Modules\Ledger\Tests;

use App\Support\Money;
use Modules\Ledger\Support\VatLine;
use PHPUnit\Framework\TestCase;

/**
 * The rule (2026-12-09): VAT is rounded half-up on each line; an invoice total is the sum of its lines.
 * A table of awkward amounts proves fromNet and fromGross agree and the totals equal the sum of the lines.
 */
final class VatTableTest extends TestCase
{
    /** @return array<string, array{0: int, 1: string, 2: int}> net minor, rate, expected VAT minor */
    public static function awkward(): array
    {
        return [
            '0.01 at 15%'  => [1, '15', 0],    // 0.0015
            '0.03 at 15%'  => [3, '15', 0],    // 0.0045
            '0.04 at 15%'  => [4, '15', 1],    // 0.006
            '0.05 at 15%'  => [5, '15', 1],    // 0.0075
            '0.10 at 15%'  => [10, '15', 2],   // 0.015 exactly half: up
            '0.30 at 15%'  => [30, '15', 5],   // 0.045 exactly half: up
            '33.33 at 15%' => [3333, '15', 500], // 4.9995
            '99.99 at 15%' => [9999, '15', 1500], // 14.9985
            '66.67 at 15%' => [6667, '15', 1000], // 10.0005
            '1.10 at 5%'   => [110, '5', 6],   // 0.055 exactly half: up
            '0.10 at 12.5%' => [10, '12.5', 1], // 0.0125
            '8.00 at 12.5%' => [800, '12.5', 100],
            '0.99 at 0%'   => [99, '0', 0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('awkward')]
    public function test_from_net_rounds_half_up(int $net, string $rate, int $vat): void
    {
        $line = VatLine::fromNet(Money::ofMinor($net, 'SAR'), $rate);

        $this->assertSame([$net, $vat, $net + $vat], [$line->net->minor, $line->vat->minor, $line->gross->minor]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('awkward')]
    public function test_from_gross_of_that_price_gives_the_same_line(int $net, string $rate, int $vat): void
    {
        $fromNet   = VatLine::fromNet(Money::ofMinor($net, 'SAR'), $rate);
        $fromGross = VatLine::fromGross($fromNet->gross, $rate);

        $this->assertSame(
            [$fromNet->net->minor, $fromNet->vat->minor, $fromNet->gross->minor],
            [$fromGross->net->minor, $fromGross->vat->minor, $fromGross->gross->minor],
        );
    }

    public function test_from_net_and_from_gross_agree_on_every_price_up_to_100_riyals(): void
    {
        foreach (['5', '10', '15', '12.5'] as $rate) {
            for ($net = 1; $net <= 10000; $net++) {
                $a = VatLine::fromNet(Money::ofMinor($net, 'SAR'), $rate);
                $b = VatLine::fromGross($a->gross, $rate);

                $this->assertSame($a->vat->minor, $b->vat->minor, "net {$net} at {$rate}%");
                $this->assertSame($net, $b->net->minor, "net {$net} at {$rate}%");
            }
        }
    }

    public function test_the_total_is_the_sum_of_the_lines_not_vat_on_the_total(): void
    {
        $lines = [
            VatLine::fromNet(Money::ofMinor(5, 'SAR'), '15'),    // vat 1 (0.0075)
            VatLine::fromNet(Money::ofMinor(5, 'SAR'), '15'),    // vat 1
            VatLine::fromNet(Money::ofMinor(3333, 'SAR'), '15'), // vat 500
            VatLine::fromNet(Money::ofMinor(9999, 'SAR'), '15'), // vat 1500
        ];

        $total = VatLine::total($lines);

        $this->assertSame(3333 + 9999 + 10, $total['net']->minor);
        $this->assertSame(1 + 1 + 500 + 1500, $total['vat']->minor);
        $this->assertSame($total['net']->minor + $total['vat']->minor, $total['gross']->minor);

        // VAT recomputed on the summed net would be 2001 (13342 x 15%); the line sum is 2002: the lines win.
        $this->assertNotSame(2001, $total['vat']->minor);
    }

    public function test_a_quantity_multiplies_the_unit_price_before_vat(): void
    {
        $line = VatLine::fromNet(Money::ofMinor(5, 'SAR'), '15', 10); // 0.50 net, 0.075 VAT -> 0.08

        $this->assertSame([50, 8, 58], [$line->net->minor, $line->vat->minor, $line->gross->minor]);
    }
}
