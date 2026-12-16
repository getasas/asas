<?php

declare(strict_types=1);

namespace Modules\Bookings\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Services\BookingFlow;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentAuthorized;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Models\Payment;
use Throwable;

/**
 * Moves a held booking when its payment changes (registered only when payments is installed). Queued, so the
 * webhook answers at once and a gateway capture (accept=auto) never runs inside it. With QUEUE_CONNECTION=sync it
 * runs inline inside the webhook, so there an error is logged and swallowed (the payment is already committed and
 * the gateway must not be told to deliver again). `bookings:sync-payments` and the client's show endpoint are the
 * nets for a lost or late event.
 *
 * It acts only on `booking:{id}` payments of a booking still awaiting payment, or of one the system cancelled for want
 * of payment when the payment succeeds late (BookingFlow::settleLatePayment), and reads the payment's status from
 * our own table (never the gateway), so an event that arrives late or out of order cannot cancel a secured booking.
 * BookingFlow owns the moves (row lock, from awaiting_payment only): a repeated event changes nothing.
 */
class HandlePaymentEvent implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 5;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 120];
    }

    public function handle(PaymentAuthorized|PaymentPaid|PaymentFailed $event): void
    {
        try {
            $this->apply($event);
        } catch (Throwable $e) {
            if (config('queue.default') !== 'sync') {
                throw $e; // the queue retries with backoff, then failed() logs
            }

            $this->failed($event, $e);
        }
    }

    private function apply(PaymentAuthorized|PaymentPaid|PaymentFailed $event): void
    {
        $payment = Payment::query()->find($event->payment->getKey());

        if ($payment === null || ! str_starts_with((string) $payment->reference, 'booking:')) {
            return;
        }

        $booking = Booking::query()->where('payment_reference', $payment->reference)->first();
        $flow    = app(BookingFlow::class);
        $taken   = in_array($payment->status, [PaymentStatus::Authorized, PaymentStatus::Paid], true);

        // Paid after the system cancelled it for want of payment: restore or refund (option late-payment), decided once under the lock.
        if ($booking !== null && $taken && BookingFlow::awaitsLateDecision($booking)) {
            $flow->settleLatePayment($booking);

            return;
        }

        if ($booking === null || $booking->status !== BookingStatus::AwaitingPayment) {
            return;
        }

        match (true) {
            $taken                                     => $flow->paymentSecured($booking),
            $payment->status === PaymentStatus::Failed => $flow->cancelByPayment($booking, 'payment_failed'),
            default                                    => null, // moved on since (voided, refunded) or still pending: the poll decides
        };
    }

    /**
     * With accept=auto the booking is already requested when the capture fails, so a retry finds nothing to do and
     * the provider accepts it by hand. The log is the alarm.
     */
    public function failed(PaymentAuthorized|PaymentPaid|PaymentFailed $event, Throwable $e): void
    {
        Log::error('Booking payment event could not be applied.', ['payment' => $event->payment->getKey(), 'error' => $e->getMessage()]);
    }
}
