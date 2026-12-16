<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use OverflowException;

/**
 * Immutable money value: an integer amount in minor units plus an ISO 4217 code.
 * No float is ever used; major-unit input is parsed from a string digit by digit.
 */
final class Money
{
    /** Largest amount accepted, in minor units (fits a signed 64-bit column with room to sum). */
    public const MAX = 9_000_000_000_000_000;

    /** Minor-unit digits per currency. Anything not listed has 2. */
    private const EXPONENTS = [
        'JPY' => 0, 'KRW' => 0, 'VND' => 0, 'CLP' => 0, 'ISK' => 0, 'UGX' => 0, 'XOF' => 0, 'XAF' => 0,
        'KWD' => 3, 'BHD' => 3, 'OMR' => 3, 'JOD' => 3, 'TND' => 3, 'IQD' => 3, 'LYD' => 3,
        'SAR' => 2, 'AED' => 2, 'QAR' => 2, 'USD' => 2, 'EUR' => 2, 'GBP' => 2, 'EGP' => 2,
    ];

    public readonly string $currency;

    public function __construct(public readonly int $minor, string $currency)
    {
        $currency = strtoupper($currency);

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException("Invalid currency code [{$currency}].");
        }

        if ($minor > self::MAX || $minor < -self::MAX) {
            throw new OverflowException('Money amount is out of range.');
        }

        $this->currency = $currency;
    }

    public static function exponent(string $currency): int
    {
        return self::EXPONENTS[strtoupper($currency)] ?? 2;
    }

    public static function ofMinor(int $minor, string $currency): self
    {
        return new self($minor, $currency);
    }

    /**
     * Parse a major-unit amount such as "12.50" or 12. Floats are refused on purpose:
     * pass a string. Significant digits beyond the currency's exponent are an error, not a rounding.
     */
    public static function fromMajor(string|int $amount, string $currency): self
    {
        $exp    = self::exponent($currency);
        $string = trim((string) $amount);

        if (preg_match('/^(-)?(\d{1,18})(?:\.(\d+))?$/', $string, $m) !== 1) {
            throw new InvalidArgumentException('Amount must be a plain decimal string.');
        }

        $fraction = $m[3] ?? '';

        if (strlen($fraction) > $exp) {
            if (trim(substr($fraction, $exp), '0') !== '') {
                throw new InvalidArgumentException("Too many decimal places for {$currency}.");
            }

            $fraction = substr($fraction, 0, $exp);
        }

        $digits = ltrim($m[2].str_pad($fraction, $exp, '0'), '0');

        if (strlen($digits) > 18) {
            throw new OverflowException('Money amount is out of range.');
        }

        $minor = (int) ($digits === '' ? '0' : $digits);

        return new self($m[1] === '-' ? -$minor : $minor, $currency);
    }

    public function toMajorString(): string
    {
        $exp  = self::exponent($this->currency);
        $abs  = (string) abs($this->minor);
        $sign = $this->minor < 0 ? '-' : '';

        if ($exp === 0) {
            return $sign.$abs;
        }

        $abs = str_pad($abs, $exp + 1, '0', STR_PAD_LEFT);

        return $sign.substr($abs, 0, -$exp).'.'.substr($abs, -$exp);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor + $other->minor, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor - $other->minor, $this->currency);
    }

    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->minor <=> $other->minor;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->minor === $other->minor;
    }

    public function isPositive(): bool
    {
        return $this->minor > 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    /** @throws InvalidArgumentException when the amount is zero or negative */
    public function assertPositive(): self
    {
        if ($this->minor <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        return $this;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException("Currency mismatch: {$this->currency} vs {$other->currency}.");
        }
    }
}
