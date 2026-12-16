<?php

declare(strict_types=1);

namespace Modules\Bookings\Console;

use Illuminate\Console\Command;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Services\BookingFlow;
use Modules\Bookings\Services\BookingPayments;
use Throwable;

/**
 * Keeps online bookings and their payments in step (scheduled every minute):
 *  - a held booking whose payment is authorized or paid becomes requested; one whose payment failed, or whose hold
 *    ran out while the payment is still pending, is cancelled by the system (a payment that lands later restores it when it can still take place, else it is refunded:
 *    late-payment option, BookingFlow::settleLatePayment);
 *  - a cancelled or rejected booking whose money was not given back yet (the gateway failed) is voided or refunded again.
 * Needs the payments module; without it nothing is online and this does nothing.
 */
class SyncPaymentsCommand extends Command
{
    protected $signature = 'bookings:sync-payments {--limit=200}';

    protected $description = 'Settle held bookings by their payment and retry unfinished voids and refunds';

    public function handle(BookingFlow $flow): int
    {
        $limit  = max(1, (int) $this->option('limit'));
        $failed = 0;
        $done   = 0;

        if (! BookingPayments::available()) {
            $this->info('The payments module is not installed.');

            return self::SUCCESS;
        }

        $payments = app(BookingPayments::class);

        Booking::query()->where('status', BookingStatus::AwaitingPayment->value)->orderBy('id')->limit($limit)->get()->each(function (Booking $booking) use ($payments, $flow, &$failed, &$done): void {
            try {
                // A hold that has no payment (it could not be started) is cancelled once its time is up.
                $booking->payment_reference === null
                    ? ($booking->hold_expires_at?->isPast() ? $flow->cancelByPayment($booking, 'payment_expired') : null)
                    : $payments->sync($booking);
                $done++;
            } catch (Throwable $e) {
                $failed++;
                $this->warn("Booking {$booking->getKey()}: {$e->getMessage()}");
            }
        });

        Booking::query()->where('release_pending', true)->orderBy('id')->limit($limit)->get()->each(function (Booking $booking) use ($flow, &$done): void {
            $flow->release($booking);
            $done++;
        });

        $this->info("Checked {$done} booking(s), {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
