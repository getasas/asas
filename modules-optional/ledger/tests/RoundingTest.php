<?php

declare(strict_types=1);

namespace Modules\Ledger\Tests;

use App\Support\Money;
use InvalidArgumentException;
use Modules\Ledger\Support\Allocator;
use Modules\Ledger\Support\Rounding;
use Modules\Ledger\Support\VatLine;
use PHPUnit\Framework\TestCase;

final class RoundingTest extends TestCase
{
    public function test_rate_part_never_loses_a_minor_unit(): void
    {
        foreach ([1, 2, 3, 7, 99, 101, 12345, 9_999_999_999] as $minor) {
            foreach (['0', '2.5', '12.5', '15', '33.3333', '100'] as $rate) {
                $split = Allocator::ratePart(Money::ofMinor($minor, 'SAR'), $rate);
                $this->assertSame($minor, $split['part']->minor + $split['rest']->minor);
            }
        }
    }

    public function test_equal_split_sums_to_the_total(): void
    {
        foreach ([1, 2, 100, 101, -100] as $minor) {
            foreach ([1, 2, 3, 7] as $parts) {
                $sum = array_sum(array_map(fn (Money $m): int => $m->minor, Allocator::equal(Money::ofMinor($minor, 'SAR'), $parts)));
                $this->assertSame($minor, $sum);
            }
        }
    }

    public function test_vat_line_with_quantity_and_currency_exponent(): void
    {
        $line = VatLine::fromNet(Money::ofMinor(1999, 'SAR'), '15', 3); // 59.97 net, 8.9955 VAT -> 9.00

        $this->assertSame([5997, 900, 6897], [$line->net->minor, $line->vat->minor, $line->gross->minor]);

        $kwd = VatLine::fromNet(Money::ofMinor(1001, 'KWD'), '5'); // 1.001 KWD, VAT 0.05005 -> 0.050

        $this->assertSame([1001, 50, 1051], [$kwd->net->minor, $kwd->vat->minor, $kwd->gross->minor]);
    }

    public function test_a_rate_must_be_a_plain_decimal_string_up_to_100(): void
    {
        foreach (['15%', '-1', '100.5', '1e2', '', '0.00001'] as $bad) {
            try {
                Rounding::percent($bad);
                $this->fail("rate {$bad} accepted");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
