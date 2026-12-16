<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentChargeback;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Support\PaymentResult;
use Tests\TestCase;

require_once __DIR__.'/RunsParallelWorkers.php';

/**
 * Real concurrency, MySQL only (skipped on sqlite; a skip is not a pass). The same dispute recorded by eight admins at
 * once posts once; chargebacks and refunds racing on one payment never take back more than was paid.
 */
final class ChargebackRaceTest extends TestCase
{
    use DatabaseTruncation, RunsParallelWorkers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->requiresServerDatabase();
    }

    protected function tearDown(): void
    {
        $this->cleanRaceTables();

        parent::tearDown();
    }

    private function paidSplitPayment(): Payment
    {
        config(['payments.driver' => 'stub', 'payments.split' => 'on', 'project.vat_rate' => '15']);
        $user    = User::query()->create(['full_name' => 'Race', 'email' => 'pay@example.test', 'is_active' => true, 'user_type' => 'client']);
        $split   = [['destination' => 'dest_A', 'amount' => Money::ofMinor(3333, 'SAR')], ['destination' => 'dest_B', 'amount' => Money::ofMinor(5000, 'SAR')]];
        $service = app(PaymentService::class);

        return $service->apply($service->create(Money::ofMinor(10000, 'SAR'), 'race-cb', $user, null, [], $split), new PaymentResult(PaymentStatus::Paid));
    }

    /** PHP for a worker: the same settings as this test. */
    private function boot(): string
    {
        return 'config(["payments.driver" => "stub", "payments.split" => "on", "project.vat_rate" => "15"]); ';
    }

    public function test_eight_admins_recording_the_same_dispute_post_it_once(): void
    {
        $payment = $this->paidSplitPayment();
        $code    = $this->boot().sprintf('echo app(Modules\Payments\Services\Chargebacks::class)->record(Modules\Payments\Models\Payment::findOrFail(%d), "dp-race", App\Support\Money::ofMinor(3000, "SAR"), 500)->id;', $payment->getKey());

        $outputs = $this->runWorkers(array_fill(0, 8, $code));
        $id      = (string) PaymentChargeback::query()->sole()->getKey();

        foreach ($outputs as $output) {
            $this->assertSame($id, trim($output), 'every admin gets the one record: '.$output);
        }

        $this->assertSame(3000, (int) $payment->refresh()->charged_back_amount);
        $this->assertSame(5, LedgerEntry::query()->where('idempotency_key', 'like', 'chargeback:dp-race%')->count());
        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    public function test_chargebacks_and_refunds_racing_never_take_back_more_than_was_paid(): void
    {
        $payment = $this->paidSplitPayment();
        $codes   = [];

        for ($i = 0; $i < 4; $i++) {
            $codes[] = $this->boot().sprintf('echo app(Modules\Payments\Services\Chargebacks::class)->record(Modules\Payments\Models\Payment::findOrFail(%d), "dp-%d", App\Support\Money::ofMinor(5000, "SAR"))->id;', $payment->getKey(), $i);
            $codes[] = $this->boot().sprintf('echo app(Modules\Payments\Services\PaymentService::class)->refund(Modules\Payments\Models\Payment::findOrFail(%d), "rf-%d", App\Support\Money::ofMinor(5000, "SAR"))->status->value;', $payment->getKey(), $i);
        }

        $this->runWorkers($codes);

        $payment->refresh();
        $refunded    = (int) PaymentRefund::query()->where('payment_id', $payment->getKey())->where('status', RefundStatus::Succeeded)->sum('amount');
        $chargedBack = (int) PaymentChargeback::query()->where('payment_id', $payment->getKey())->sum('amount');

        $this->assertSame(10000, $refunded + $chargedBack, 'two of the eight win, the rest are refused');
        $this->assertSame($refunded, (int) $payment->refunded_amount);
        $this->assertSame($chargedBack, (int) $payment->charged_back_amount);
        $this->assertSame(0, $payment->refundableMinor());
        $this->assertGreaterThanOrEqual(0, (int) $payment->splits()->get()->min(fn ($split) => $split->refundableMinor()));
        $this->artisan('ledger:verify')->assertExitCode(0);
    }
}
