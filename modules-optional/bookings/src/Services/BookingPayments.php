<?php

declare(strict_types=1);

namespace Modules\Bookings\Services;

use App\Support\Money;
use Illuminate\Support\Facades\Log;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Models\Booking;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;
use Throwable;

/**
 * Everything the bookings module asks of payments (online mode only). Money is moved by payments and posted to the
 * ledger by payments; this class never posts. **Nothing here may run inside a database transaction**: every method
 * calls a gateway.
 *
 * The payment reference is `booking:{id}`. What happens to the money, by when:
 *   booked        authorize (capture=manual) or pay (capture=auto), the slot is held meanwhile
 *   accepted      capture, when it was only authorized
 *   rejected, or cancelled before capture      void
 *   rejected, or cancelled after capture/paid  refund of all that is left, to the original method
 *   no-show, completed                         the money stays (no refund)
 */
class BookingPayments
{
    public function __construct(private readonly PaymentService $payments) {}

    public static function available(): bool
    {
        return class_exists(PaymentService::class);
    }

    public static function reference(Booking $booking): string
    {
        return 'booking:'.$booking->getKey();
    }

    public function find(Booking $booking): ?Payment
    {
        return $booking->payment_reference === null ? null : Payment::query()->where('reference', $booking->payment_reference)->first();
    }

    /** Create the payment and remember its reference on the booking. A gateway failure rises and the caller cancels the booking. */
    public function start(Booking $booking): Payment
    {
        $total = Money::ofMinor($booking->total_minor, $booking->currency);
        $split = null;

        if (in_array(config('payments.split'), ['on', true, 'true', '1'], true)) {
            $destination = (string) $booking->provider->gateway_destination_id;
            $part        = $total->minor - $booking->commission_minor;
            $split       = $part > 0 ? [['destination' => $destination, 'amount' => Money::ofMinor($part, $booking->currency)]] : [];
        }

        $payment = $this->payments->create($total, self::reference($booking), $booking->customer, $booking, ['description' => 'Booking #'.$booking->getKey()], $split);

        $booking->forceFill(['payment_reference' => $payment->reference])->save();

        return $payment;
    }

    /** Take the money of an authorized payment before the booking becomes accepted. A paid payment needs nothing. */
    public function capture(Booking $booking): void
    {
        $payment = $this->find($booking);

        if ($payment === null) {
            return;
        }

        $payment = $this->payments->refresh($payment);

        if ($payment->status === PaymentStatus::Authorized) {
            $this->payments->capture($payment);

            return;
        }

        if (! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true)) {
            throw BookingException::paymentUnavailable(__('The payment of this booking is not secured.'));
        }
    }

    /**
     * Give the customer the money back: void an authorization, refund a payment, leave a still pending one alone
     * (it is settled by payments:reconcile; the booking stays flagged until it is). Clears `release_pending`
     * when nothing is left to do. A gateway failure keeps the flag, so bookings:sync-payments tries again.
     */
    public function release(Booking $booking): void
    {
        $booking = $booking->fresh() ?? $booking; // a stale copy must not refund a booking another caller just restored

        if (! $booking->release_pending) {
            return;
        }

        try {
            $payment = $this->find($booking);

            if ($payment === null) {
                $booking->forceFill(['release_pending' => false])->save();

                return;
            }

            $payment = $this->payments->refresh($payment);

            // It succeeded after the system cancelled the booking for want of it: restore or refund is decided under the lock first.
            if (BookingFlow::awaitsLateDecision($booking) && in_array($payment->status, [PaymentStatus::Authorized, PaymentStatus::Paid], true)) {
                app(BookingFlow::class)->settleLatePayment($booking);

                return;
            }

            $done = match ($payment->status) {
                PaymentStatus::Authorized                             => $this->void($payment),
                PaymentStatus::Paid, PaymentStatus::PartiallyRefunded => $this->refund($booking, $payment),
                PaymentStatus::Pending                                => false,
                default                                               => true, // failed, voided, refunded: nothing to give back
            };

            if ($done) {
                $booking->forceFill(['release_pending' => false])->save();
            }
        } catch (Throwable $e) {
            Log::warning('Booking payment release failed; it will be retried.', ['booking' => $booking->getKey(), 'error' => $e->getMessage()]);
        }
    }

    private function void(Payment $payment): bool
    {
        $this->payments->void($payment);

        return true;
    }

    private function refund(Booking $booking, Payment $payment): bool
    {
        if ($payment->refundableMinor() > 0) {
            $this->payments->refund($payment, 'booking:'.$booking->getKey().':refund', null, 'Booking '.$booking->status->value);
        }

        return true;
    }

    /**
     * Move an online booking by what its payment says now (asks the gateway). The payment events (HandlePaymentEvent) do
     * this at once; this is the net under them, used by the client's show endpoint and by
     * bookings:sync-payments, for a lost webhook or a stopped queue worker.
     *
     *  - awaiting payment, payment authorized or paid : the booking becomes requested (and accepted with accept=auto)
     *  - awaiting payment, payment failed or voided   : cancelled by the system
     *  - awaiting payment, hold expired, still pending: cancelled by the system; a payment that lands later restores it
     *    when it can still take place (late-payment=restore), else it is refunded (BookingFlow::settleLatePayment)
     * The payment is asked at the gateway first, so a payment that landed just as the hold ran out is never lost.
     */
    public function sync(Booking $booking): Booking
    {
        if ($booking->status !== BookingStatus::AwaitingPayment) {
            return $booking;
        }

        $flow    = app(BookingFlow::class);
        $payment = $this->find($booking);

        if ($payment !== null) {
            try {
                $payment = $this->payments->refresh($payment);
            } catch (Throwable $e) {
                Log::warning('Booking payment status could not be read.', ['booking' => $booking->getKey(), 'error' => $e->getMessage()]);
            }
        }

        $status = $payment?->status;

        if (in_array($status, [PaymentStatus::Authorized, PaymentStatus::Paid], true)) {
            return $flow->paymentSecured($booking);
        }

        if (in_array($status, [PaymentStatus::Failed, PaymentStatus::Voided], true)) {
            return $flow->cancelByPayment($booking, 'payment_failed');
        }

        if ($booking->hold_expires_at !== null && $booking->hold_expires_at->isPast()) {
            return $flow->cancelByPayment($booking, 'payment_expired');
        }

        return $booking;
    }
}
