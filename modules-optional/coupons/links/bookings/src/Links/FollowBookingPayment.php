<?php

declare(strict_types=1);

namespace Modules\Coupons\Links;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Bookings\Models\Booking;
use Modules\Coupons\Services\CouponCheckout;
use Modules\Coupons\Services\CouponLedger;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Events\PaymentRefunded;
use Modules\Payments\Models\Payment;
use Throwable;

/**
 * A booking's payment was paid or refunded: the use is confirmed and the ledger's record of what the platform paid
 * follows the money. It reads the amounts from the payment, not the event, so the order of events does not matter.
 */
class FollowBookingPayment implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 5;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 120];
    }

    public function handle(PaymentPaid|PaymentRefunded $event): void
    {
        try {
            $payment = Payment::query()->find($event->payment->getKey());

            if ($payment === null || $payment->payable_type !== (new Booking)->getMorphClass()) {
                return;
            }

            $checkout = app(CouponCheckout::class);
            $use      = $checkout->latest($payment->payable_type, (int) $payment->payable_id);

            if ($use === null) {
                return;
            }

            if ($event instanceof PaymentPaid) {
                $checkout->confirm($use, $payment->reference);
            }

            app(CouponLedger::class)->settle($use, $payment->reference, (int) $payment->amount, (int) $payment->refunded_amount);
        } catch (Throwable $e) {
            if (config('queue.default') !== 'sync') {
                throw $e; // the queue retries with backoff
            }

            report($e);
        }
    }
}
