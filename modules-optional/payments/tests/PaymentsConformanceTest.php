<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Models\LedgerLine;
use Modules\Ledger\Testing\LedgerConformance;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Support\PaymentResult;

require_once __DIR__.'/PaymentsTestCase.php';

/**
 * Every money module passes the ledger conformance checks (docs/MODULE-CONVENTIONS.md). Here: payments with split on,
 * posted through the payments API. A payment of the conformance key is all the platform's (one entry); the rounding
 * check also pays split payments of many amounts and reads the parts back from the journal.
 */
final class PaymentsConformanceTest extends PaymentsTestCase
{
    use LedgerConformance;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.split' => 'on', 'project.vat_rate' => '15']);
    }

    private function pay(Money $amount, string $reference, array $split): int
    {
        $service = app(PaymentService::class);
        $payment = $service->create($amount, $reference, $this->user, null, [], $split);
        $service->apply($payment, new PaymentResult(PaymentStatus::Paid));

        return $payment->getKey();
    }

    protected function conformancePost(string $key): void
    {
        $this->pay(Money::ofMinor(2500, 'SAR'), $key, []);
    }

    /** Payment of $total to two destinations (a third each, rounded down) and the platform's rest; the parts come from the journal. */
    protected function conformanceSplit(Money $total): ?array
    {
        $third = intdiv($total->minor, 3);
        $split = $third > 0 ? [
            ['destination' => 'dest_A', 'amount' => Money::ofMinor($third, 'SAR')],
            ['destination' => 'dest_B', 'amount' => Money::ofMinor($third, 'SAR')],
        ] : [];

        $this->pay($total, 'conformance-split-'.$total->minor, $split);

        $entries = LedgerEntry::query()->where('idempotency_key', 'like', 'payment:conformance-split-'.$total->minor.':%')->orderBy('id')->pluck('id');

        return LedgerLine::query()->whereIn('entry_id', $entries)->where('amount', '<', 0)->orderBy('id')->pluck('amount')
            ->map(fn ($minor) => Money::ofMinor(-(int) $minor, 'SAR'))->all();
    }
}
