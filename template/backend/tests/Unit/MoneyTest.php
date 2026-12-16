<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_major_strings_parse_to_minor_units_without_float_error(): void
    {
        $this->assertSame(1999, Money::fromMajor('19.99', 'SAR')->minor);
        $this->assertSame(1000, Money::fromMajor(10, 'USD')->minor);
        $this->assertSame(5, Money::fromMajor('0.05', 'EUR')->minor);
        $this->assertSame(1234, Money::fromMajor('1.234', 'KWD')->minor);
        $this->assertSame(5, Money::fromMajor('5', 'JPY')->minor);
        $this->assertSame(1050, Money::fromMajor('10.500', 'SAR')->minor, 'trailing zeros beyond the exponent are harmless');
    }

    public function test_extra_significant_decimals_are_refused_not_rounded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromMajor('1.005', 'SAR');
    }

    public function test_garbage_input_is_refused(): void
    {
        foreach (['abc', '1e3', '1,5', '', '.5', '1.', ' '] as $bad) {
            try {
                Money::fromMajor($bad, 'SAR');
                $this->fail("accepted [{$bad}]");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_to_major_string_round_trips(): void
    {
        $this->assertSame('19.99', Money::ofMinor(1999, 'SAR')->toMajorString());
        $this->assertSame('0.05', Money::ofMinor(5, 'USD')->toMajorString());
        $this->assertSame('-0.05', Money::ofMinor(-5, 'USD')->toMajorString());
        $this->assertSame('1.234', Money::ofMinor(1234, 'KWD')->toMajorString());
        $this->assertSame('0.001', Money::ofMinor(1, 'KWD')->toMajorString());
        $this->assertSame('500', Money::ofMinor(500, 'JPY')->toMajorString());
        $this->assertSame('0.00', Money::ofMinor(0, 'SAR')->toMajorString());
    }

    public function test_arithmetic_and_comparison(): void
    {
        $a = Money::ofMinor(100, 'SAR');
        $b = Money::ofMinor(250, 'SAR');

        $this->assertSame(350, $a->add($b)->minor);
        $this->assertSame(-150, $a->subtract($b)->minor);
        $this->assertSame(-1, $a->compare($b));
        $this->assertTrue($a->equals(Money::ofMinor(100, 'sar')));
    }

    public function test_currency_mismatch_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::ofMinor(1, 'SAR')->add(Money::ofMinor(1, 'USD'));
    }

    public function test_overflow_is_refused(): void
    {
        $this->expectException(OverflowException::class);
        Money::ofMinor(Money::MAX, 'SAR')->add(Money::ofMinor(1, 'SAR'));
    }

    public function test_huge_major_amount_is_refused(): void
    {
        $this->expectException(OverflowException::class);
        Money::fromMajor('99999999999999999', 'SAR');
    }

    public function test_assert_positive(): void
    {
        $this->assertSame(1, Money::ofMinor(1, 'SAR')->assertPositive()->minor);

        $this->expectException(InvalidArgumentException::class);
        Money::ofMinor(0, 'SAR')->assertPositive();
    }

    public function test_bad_currency_code_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::ofMinor(1, 'SA');
    }
}
