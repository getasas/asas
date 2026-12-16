<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Services\WebhookInbox;
use Modules\Payments\Support\PaymentResult;
use Tests\TestCase;

require_once __DIR__.'/RunsParallelWorkers.php';

/**
 * Real concurrency, MySQL only (skipped on sqlite; a skip is not a pass). Eight processes hit one payment at once:
 * the payment moves once and PaymentPaid fires once, whoever wins.
 */
final class PaymentRaceTest extends TestCase
{
    use DatabaseTruncation, RunsParallelWorkers;

    private string $paidLog = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->requiresServerDatabase();

        $this->paidLog = storage_path('framework/testing/paid-'.uniqid().'.log');
        @mkdir(dirname($this->paidLog), 0777, true);
    }

    protected function tearDown(): void
    {
        $this->cleanRaceTables();
        if ($this->paidLog !== '') {
            @unlink($this->paidLog);
        }

        parent::tearDown();
    }

    private function pendingStubPayment(array $meta = []): Payment
    {
        $user = User::query()->create(['full_name' => 'Race', 'email' => 'pay@example.test', 'is_active' => true, 'user_type' => 'client']);

        return Payment::query()->forceCreate([
            'user_id' => $user->getKey(), 'driver' => 'stub', 'reference' => 'race-1', 'gateway_reference' => 'stub_race',
            'amount'  => 5000, 'currency' => 'SAR', 'status' => PaymentStatus::Pending, 'meta' => $meta ?: null,
        ]);
    }

    /** PHP for a worker: count PaymentPaid in a shared file. */
    private function countPaid(): string
    {
        return sprintf('Illuminate\Support\Facades\Event::listen(Modules\Payments\Events\PaymentPaid::class, fn () => file_put_contents(%s, "1", FILE_APPEND | LOCK_EX)); ', var_export($this->paidLog, true));
    }

    private function paidCount(): int
    {
        return strlen((string) @file_get_contents($this->paidLog));
    }

    public function test_eight_deliveries_of_one_event_settle_the_payment_once(): void
    {
        $payment = $this->pendingStubPayment();
        $code    = $this->countPaid()
            .'$body = json_encode(["id" => "evt_race", "payment" => "stub_race", "status" => "paid"]); '
            .'echo app(Modules\Payments\Services\PaymentService::class)->handleWebhook("stub", $body, ["x-stub-signature" => hash_hmac("sha256", $body, (string) config("app.key"))]);';

        $outputs = $this->runWorkers(array_fill(0, 8, $code));

        $this->assertSame([], array_values(array_filter($outputs, fn ($o) => str_contains($o, 'ERR'))), implode("\n", $outputs));
        $this->assertSame(1, count(array_filter($outputs, fn ($o) => $o === 'processed')), implode(', ', $outputs));
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(1, DB::table('payment_events')->count());
        $this->assertSame(WebhookInbox::PROCESSED, DB::table('payment_events')->value('status'));
        $this->assertSame(1, $this->paidCount());
    }

    public function test_a_settle_waiting_on_another_processs_lock_does_not_settle_twice(): void
    {
        $payment = $this->pendingStubPayment();
        $paid    = 0;
        Event::listen(PaymentPaid::class, function () use (&$paid): void {
            $paid++;
        });

        // The other process (a webhook) takes the row lock, marks the payment paid and holds the lock.
        $worker = $this->holdLocksInWorker(
            $this->countPaid()
            .'$p = Modules\Payments\Models\Payment::query()->lockForUpdate()->findOrFail('.$payment->getKey().'); '
            .'app(Modules\Payments\Services\PaymentService::class)->apply($p, new Modules\Payments\Support\PaymentResult(Modules\Payments\Enums\PaymentStatus::Paid)); ',
        );

        // This process (reconcile) runs into the lock, then must find the payment already paid.
        app(PaymentService::class)->apply($payment, new PaymentResult(PaymentStatus::Paid));

        $this->assertSame('done', $this->finishWorker($worker));
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(1, $this->paidCount(), 'the worker announced it');
        $this->assertSame(0, $paid, 'this process must not announce it again');
    }

    public function test_reconcile_racing_webhooks_settles_the_payment_once(): void
    {
        $payment = $this->pendingStubPayment(['stub_status' => 'paid']);
        $webhook = $this->countPaid()
            .'$body = json_encode(["id" => "evt_".getmypid(), "payment" => "stub_race", "status" => "paid"]); '
            .'echo app(Modules\Payments\Services\PaymentService::class)->handleWebhook("stub", $body, ["x-stub-signature" => hash_hmac("sha256", $body, (string) config("app.key"))]);';
        $reconcile = $this->countPaid().'echo app(Modules\Payments\Services\PaymentService::class)->refresh(Modules\Payments\Models\Payment::query()->findOrFail('.$payment->getKey().'))->status->value;';

        $outputs = $this->runWorkers([...array_fill(0, 4, $webhook), ...array_fill(0, 4, $reconcile)]);

        $this->assertSame([], array_values(array_filter($outputs, fn ($o) => str_contains($o, 'ERR'))), implode("\n", $outputs));
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(1, $this->paidCount());
    }

    public function test_six_full_refunds_at_once_refund_the_payment_once(): void
    {
        $payment = $this->pendingStubPayment();
        $payment->forceFill(['status' => PaymentStatus::Paid])->save();
        $code = 'try { echo app(Modules\Payments\Services\PaymentService::class)->refund(Modules\Payments\Models\Payment::query()->findOrFail('.$payment->getKey().'), "race-rf-".getmypid())->status->value; } '
            .'catch (Modules\Payments\Exceptions\RefundNotAllowed $e) { echo "refused"; }';

        $outputs = $this->runWorkers(array_fill(0, 6, $code));

        $this->assertSame([], array_values(array_filter($outputs, fn ($o) => str_contains($o, 'ERR'))), implode("\n", $outputs));
        $this->assertSame(1, count(array_filter($outputs, fn ($o) => $o === 'succeeded')), implode(', ', $outputs));
        $this->assertSame(5, count(array_filter($outputs, fn ($o) => $o === 'refused')), implode(', ', $outputs));
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $this->assertSame(5000, $payment->fresh()->refunded_amount);
        $this->assertSame(1, DB::table('payment_refunds')->count());
    }
}
