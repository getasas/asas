<?php

declare(strict_types=1);

namespace Modules\Ledger\Tests;

use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Platform;
use Modules\Ledger\Support\Allocator;
use Modules\Ledger\Testing\LedgerConformance;
use Modules\Ledger\Testing\TestOwner;
use Tests\TestCase;

/** The conformance trait run against a plain split-payout capture, as a money module would post it. */
final class LedgerConformanceTest extends TestCase
{
    use LedgerConformance, RefreshDatabase;

    protected function conformancePost(string $key): void
    {
        [$commission, $share] = $this->conformanceSplit(Money::ofMinor(11500, 'SAR'));

        app(Ledger::class)->post("payment:{$key}:captured", 'payment.captured', [
            Line::debit(new Platform, AccountType::RECEIVABLE, Money::ofMinor(11500, 'SAR')),
            Line::credit(TestOwner::make(1), AccountType::EARNINGS, $share),
            Line::credit(new Platform, AccountType::COMMISSION, $commission),
        ], rule: 'rate_part_half_up');
    }

    protected function conformanceSplit(Money $total): array
    {
        $split = Allocator::ratePart($total, '12.5');

        return [$split['part'], $split['rest']];
    }
}
