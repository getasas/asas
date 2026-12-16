<?php

declare(strict_types=1);

namespace Modules\DashboardStats;

use Closure;
use InvalidArgumentException;

/**
 * One number (or one breakdown) a module contributes. The contract, kept small on purpose:
 *
 *   key      unique, snake_case with a module prefix by habit (`bookings.today`)
 *   label    ar and en
 *   scope    `admin` (platform staff) or `provider` (one provider's own numbers)
 *   type     `count` (integer), `money` (minor units in the project currency, read from the ledger only),
 *            `breakdown` (a map of label => integer, for example bookings by status)
 *   value    Closure(Context): int|array<string,int> for the period
 *   rows     optional Closure(Context): iterable<array{0: CarbonInterface|string, 1: int}>: [UTC time, amount]
 *            per event; the series by day or month is built from it. A metric with no rows has no series.
 *
 * `money` is true exactly when the type is money: such a metric is never cached and sits behind the money routes.
 */
final class Metric
{
    public const ADMIN = 'admin';

    public const PROVIDER = 'provider';

    public const COUNT = 'count';

    public const MONEY = 'money';

    public const BREAKDOWN = 'breakdown';

    /** @param  array{ar: string, en: string}  $label */
    public function __construct(
        public readonly string $key,
        public readonly array $label,
        public readonly string $scope,
        public readonly string $type,
        public readonly Closure $value,
        public readonly ?Closure $rows = null,
    ) {
        if (! in_array($scope, [self::ADMIN, self::PROVIDER], true)) {
            throw new InvalidArgumentException("Metric [{$key}]: scope must be admin or provider.");
        }

        if (! in_array($type, [self::COUNT, self::MONEY, self::BREAKDOWN], true)) {
            throw new InvalidArgumentException("Metric [{$key}]: type must be count, money or breakdown.");
        }

        if ($type === self::BREAKDOWN && $rows !== null) {
            throw new InvalidArgumentException("Metric [{$key}]: a breakdown has no series.");
        }
    }

    public function isMoney(): bool
    {
        return $this->type === self::MONEY;
    }
}
