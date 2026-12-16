<?php

declare(strict_types=1);

namespace Modules\Bookings\Services;

use App\Models\User;
use App\Support\Money;
use App\Support\ProjectCurrency;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Bookings\Contracts\BookingCommission;
use Modules\Bookings\Contracts\CheckoutCode;
use Modules\Bookings\Contracts\CodeCheckout;
use Modules\Bookings\Contracts\ServicePricing;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Events\BookingAccepted;
use Modules\Bookings\Events\BookingCancelled;
use Modules\Bookings\Events\BookingCompleted;
use Modules\Bookings\Events\BookingLatePaymentRefunded;
use Modules\Bookings\Events\BookingNoShow;
use Modules\Bookings\Events\BookingRejected;
use Modules\Bookings\Events\BookingRequested;
use Modules\Bookings\Events\BookingRestored;
use Modules\Bookings\Events\BookingStarted;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingItem;
use Modules\Ledger\Support\VatLine;
use Modules\Providers\Models\Provider;
use Throwable;

/**
 * Every change of a booking goes through here: one state machine (BookingStatus), one lock, one event per move.
 *
 * Creating a booking locks the provider row, checks the slot again and inserts, in one transaction, so two
 * customers cannot take the last place. Gateway calls (payment, capture, void, refund) happen outside any
 * transaction: before a move when the move depends on them (capture before accept), after it otherwise
 * (void or refund after a reject or cancel, retried by bookings:sync-payments when the gateway fails).
 */
class BookingFlow
{
    public function __construct(private readonly Availability $availability, private readonly BookingCommission $commission, private readonly ServicePricing $pricing, private readonly CheckoutCode $codes) {}

    /**
     * @param  list<int>  $serviceIds  services of this provider, at least one
     * @param  string|null  $code  a code the customer typed; refused unless a module takes codes (CheckoutCode)
     */
    public function create(User $customer, Provider $provider, array $serviceIds, CarbonInterface $startsAt, ?string $notes = null, ?string $code = null): Booking
    {
        if (! $provider->isActive()) {
            throw BookingException::invalid('BOOKING_PROVIDER_UNAVAILABLE', __('This provider is not taking bookings.'));
        }

        $serviceIds = array_values(array_unique(array_map('intval', $serviceIds)));
        $services   = BookableService::query()->where('provider_id', $provider->getKey())->where('is_active', true)->whereIn('id', $serviceIds)->get()->keyBy('id');

        if ($serviceIds === [] || $services->count() !== count($serviceIds) || count($serviceIds) > (int) config('bookings.max_services', 10)) {
            throw BookingException::invalid('BOOKING_INVALID_SERVICES', __('Pick one or more active services of this provider.'));
        }

        $currency = ProjectCurrency::code();
        $rate     = (string) config('project.vat_rate', '0');
        $lines    = [];
        $duration = 0;
        $quote    = $this->pricing->quote($provider, $services, now());
        $discount = [];

        foreach ($serviceIds as $id) {
            // A pricing module may lower the price before VAT; never below zero. VAT is then per line on the discounted net.
            $list          = (int) $services[$id]->price_minor;
            $discount[$id] = isset($quote[$id]) ? max(0, min($quote[$id]->minor, $list)) : 0;
            $lines[$id]    = VatLine::fromNet(Money::ofMinor($list - $discount[$id], $currency), $rate);
            $duration += (int) $services[$id]->duration_minutes;
        }

        // A typed code comes on top of the pricing module's discounts. $before keeps the lines as they were without it.
        $before = $lines;
        $typed  = null;
        $off    = [];

        if ($code !== null && trim($code) !== '') {
            $typed = $this->codes->quote($customer, $provider, $code, new CodeCheckout(
                lines: array_map(fn (VatLine $line): int => $line->net->minor, $lines),
                discounted: array_sum($discount) > 0,
                paidInApp: config('bookings.payment') === 'online',
            ));

            foreach ($serviceIds as $id) {
                $off[$id]   = max(0, min($typed->lines[$id] ?? 0, $lines[$id]->net->minor));
                $lines[$id] = VatLine::fromNet(Money::ofMinor($lines[$id]->net->minor - $off[$id], $currency), $rate);
            }
        }

        $totals = VatLine::total(array_values($lines));
        $full   = VatLine::total(array_values($before));
        $saved  = $full['gross']->minor - $totals['gross']->minor;
        $online = config('bookings.payment') === 'online' && $totals['gross']->isPositive();

        // A code may not make a booking that is paid in the app free: nothing would hold the slot.
        if ($typed !== null && config('bookings.payment') === 'online' && ! $totals['gross']->isPositive()) {
            throw BookingException::codeNotUsable();
        }

        $part = 0;

        if ($online && $typed?->platformFunded && $this->splitting()) {
            // The provider's share stays what it was without the code; the platform's part pays for the discount.
            $part = $this->platformPart($provider, $full['net'], $full['gross']) - $saved;

            if ($part < 0) {
                throw BookingException::codeNotUsable();
            }
        } elseif ($online) {
            $part = $this->platformPart($provider, $totals['net'], $totals['gross']);
        }

        $buffer = max(0, (int) config('bookings.buffer_minutes', 0));
        $start  = CarbonImmutable::instance($startsAt)->utc()->setSecond(0)->setMicrosecond(0);

        $booking = DB::transaction(function () use ($customer, $provider, $services, $serviceIds, $lines, $totals, $online, $part, $buffer, $start, $duration, $notes, $currency, $quote, $discount, $typed, $off, $saved, $rate): Booking {
            // One booking at a time per provider: the lock is what makes the slot check below trustworthy.
            Provider::query()->whereKey($provider->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->availability->isFree((int) $provider->getKey(), $start, $duration)) {
                throw BookingException::slotUnavailable();
            }

            $mode = (string) config('bookings.payment', 'at-venue');
            $now  = now();

            $booking = Booking::query()->forceCreate([
                'provider_id'      => $provider->getKey(),
                'customer_id'      => $customer->getKey(),
                'status'           => $online ? BookingStatus::AwaitingPayment : BookingStatus::Requested,
                'payment_mode'     => $online ? 'online' : ($mode === 'none' ? 'none' : 'at-venue'),
                'starts_at'        => $start,
                'ends_at'          => $start->addMinutes($duration),
                'blocks_until'     => $start->addMinutes($duration + $buffer),
                'duration_minutes' => $duration,
                'currency'         => $currency,
                'subtotal_minor'   => $totals['net']->minor,
                'vat_minor'        => $totals['vat']->minor,
                'total_minor'      => $totals['gross']->minor,
                'commission_minor' => $part,
                'notes'            => $notes,
                'hold_expires_at'  => $online ? $now->copy()->addMinutes((int) config('bookings.hold_minutes', 15)) : null,
                'requested_at'     => $online ? null : $now,
            ]);

            foreach ($serviceIds as $id) {
                $taken = $discount[$id] + ($off[$id] ?? 0);

                BookingItem::query()->forceCreate([
                    'booking_id'       => $booking->getKey(),
                    'service_id'       => $id,
                    'name_ar'          => $services[$id]->name_ar,
                    'name_en'          => $services[$id]->name_en,
                    'duration_minutes' => $services[$id]->duration_minutes,
                    'price_minor'      => $lines[$id]->net->minor,
                    'list_price_minor' => $taken > 0 ? (int) $services[$id]->price_minor : null,
                    'discount_minor'   => $taken,
                    'pricing_ref'      => $discount[$id] > 0 ? $quote[$id]->ref : (($off[$id] ?? 0) > 0 ? $typed->ref : null),
                    'vat_rate'         => $lines[$id]->rate,
                    'vat_minor'        => $lines[$id]->vat->minor,
                    'total_minor'      => $lines[$id]->gross->minor,
                ]);
            }

            // Under the provider lock: the pricing module takes what it promised (a use of a limited offer) or refuses.
            if (array_filter($discount) !== []) {
                $this->pricing->redeem($booking, array_intersect_key($quote, array_filter($discount)), $now);
            }

            // After the pricing module: every module takes its locks in the same order (provider, offers, then the code).
            if ($typed !== null) {
                $this->codes->redeem($booking, $customer, $typed, $saved, $rate);
            }

            if (! $online) {
                event(new BookingRequested($booking));
            }

            return $booking;
        });

        if ($online) {
            return $this->startPayment($booking);
        }

        return config('bookings.accept') === 'auto' ? $this->accept($booking) : $booking;
    }

    /**
     * An online hold is secured (payment authorized or paid): it becomes requested, and accepted with accept=auto.
     * The payment event, the show poll and the minute command can all arrive for the same hold: the one that loses the
     * row lock finds it moved already and returns the booking as it is, so only the winner captures.
     */
    public function paymentSecured(Booking $booking): Booking
    {
        try {
            $booking = $this->move($booking, BookingStatus::Requested, ['requested_at' => now(), 'hold_expires_at' => null], BookingRequested::class, onlyFrom: BookingStatus::AwaitingPayment);
        } catch (BookingException $e) {
            return $this->movedByAnother($booking, $e);
        }

        return config('bookings.accept') === 'auto' ? $this->accept($booking) : $booking;
    }

    /** The system cancels a hold whose payment failed or whose time ran out (same race rule as paymentSecured). */
    public function cancelByPayment(Booking $booking, string $reason): Booking
    {
        try {
            return $this->cancelNow($booking, Booking::CANCELLED_BY_SYSTEM, $reason);
        } catch (BookingException $e) {
            return $this->movedByAnother($booking, $e);
        }
    }

    /**
     * The payment of a booking the system cancelled for want of it (`payment_expired`) succeeded later (authorized or
     * paid; a payment the gateway did not answer can settle up to payments.in_doubt_fail_after_minutes later). Decided
     * once, under the provider lock then the booking lock (the order create() uses), before any gateway call:
     *  - late-payment=restore (default) and the booking can still take place: it is requested again (BookingRestored),
     *    `release_pending` is cleared so nothing refunds it, and with accept=auto it is accepted (which captures);
     *  - otherwise (option refund, slot taken, start time passed, provider not active, or the customer booked again with
     *    this provider after the cancel): `late_payment = refunded` (BookingLatePaymentRefunded) and the money is given
     *    back (void or refund; a failure is retried by bookings:sync-payments).
     * The payment event, the minute command and a retried release can all call this: the loser finds `late_payment` set
     * and only carries out what the winner decided. Bookings never posts to the ledger: payments posted the sale when
     * the payment became paid, and a restore posts nothing.
     */
    public function settleLatePayment(Booking $booking): Booking
    {
        $decided = DB::transaction(function () use ($booking): ?string {
            Provider::query()->whereKey($booking->provider_id)->lockForUpdate()->first();
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();

            if (! self::awaitsLateDecision($locked)) {
                return null;
            }

            if (config('bookings.late_payment', 'restore') === 'restore' && $this->restorable($locked)) {
                $now = now();
                $locked->forceFill([
                    'status'          => BookingStatus::Requested,
                    'late_payment'    => Booking::LATE_RESTORED,
                    'restored_at'     => $now,
                    'requested_at'    => $now,
                    'cancelled_by'    => null,
                    'reason'          => null,
                    'cancelled_at'    => null,
                    'hold_expires_at' => null,
                    'release_pending' => false,
                ])->save();
                event(new BookingRestored($locked));

                return Booking::LATE_RESTORED;
            }

            $locked->forceFill(['late_payment' => Booking::LATE_REFUNDED])->save();
            event(new BookingLatePaymentRefunded($locked));

            return Booking::LATE_REFUNDED;
        });

        $fresh = $booking->fresh();

        if ($decided === Booking::LATE_RESTORED) {
            return config('bookings.accept') === 'auto' ? $this->accept($fresh) : $fresh;
        }

        return $fresh->late_payment === Booking::LATE_REFUNDED ? $this->release($fresh) : $fresh;
    }

    /** Cancelled by the system because its payment did not arrive in time, online, and no late-payment decision yet. */
    public static function awaitsLateDecision(Booking $booking): bool
    {
        return $booking->status       === BookingStatus::Cancelled
            && $booking->cancelled_by === Booking::CANCELLED_BY_SYSTEM
            && $booking->reason       === 'payment_expired'
            && $booking->late_payment === null
            && $booking->isOnline();
    }

    /**
     * The checks a new booking passes, on the locked row (provider locked first): provider active, start still in the
     * future, inside the hours, not a day off, the slot free (other live bookings and holds count). lead_hours and
     * max_days_ahead are skipped: both were met when it was booked (council 2026-12-13-late-payment). A customer who
     * booked again with this provider after the cancel is refunded, so nobody ends up with two paid bookings.
     */
    private function restorable(Booking $locked): bool
    {
        $provider = Provider::query()->find($locked->provider_id);

        if ($provider === null || ! $provider->isActive() || ! $locked->starts_at->isFuture()) {
            return false;
        }

        $rebooked = Booking::query()->where('customer_id', $locked->customer_id)->where('provider_id', $locked->provider_id)
            ->whereKeyNot($locked->getKey())->whereIn('status', BookingStatus::liveValues())
            ->when($locked->cancelled_at !== null, fn ($q) => $q->where('created_at', '>=', $locked->cancelled_at))
            ->exists();

        return ! $rebooked && $this->availability->isFree((int) $locked->provider_id, $locked->starts_at, (int) $locked->duration_minutes, window: false);
    }

    /** A refused move on a hold that is no longer awaiting payment means another caller moved it: not an error. */
    private function movedByAnother(Booking $booking, BookingException $e): Booking
    {
        $fresh = $booking->fresh();

        if ($fresh === null || $fresh->status === BookingStatus::AwaitingPayment) {
            throw $e;
        }

        return $fresh;
    }

    /** The provider accepts. An online booking's money is captured first (outside any transaction). */
    public function accept(Booking $booking): Booking
    {
        $this->assertCan($booking, BookingStatus::Accepted);
        $captured = false;

        if ($booking->isOnline()) {
            app(BookingPayments::class)->capture($booking);
            $captured = true;
        }

        try {
            return $this->move($booking, BookingStatus::Accepted, ['accepted_at' => now()], BookingAccepted::class);
        } catch (Throwable $e) {
            // The booking changed under us after the money was taken (cancelled meanwhile): give it back.
            $fresh = $captured ? $booking->fresh() : null;

            if ($fresh !== null && in_array($fresh->status, [BookingStatus::Cancelled, BookingStatus::Rejected], true)) {
                $fresh->forceFill(['release_pending' => true])->save();
                $this->release($fresh);
            }

            throw $e;
        }
    }

    public function reject(Booking $booking, string $reason): Booking
    {
        $booking = $this->move($booking, BookingStatus::Rejected, $this->cancelAttrs(Booking::CANCELLED_BY_PROVIDER, $reason, $booking), BookingRejected::class);

        return $this->release($booking);
    }

    /** By the customer (the cancel window applies), the provider or the admin (always), or the system. */
    public function cancel(Booking $booking, string $by, ?string $reason = null): Booking
    {
        return $this->cancelNow($booking, $by, $reason);
    }

    public function start(Booking $booking): Booking
    {
        $early = max(0, (int) config('bookings.start_early_minutes', 30));

        return $this->move($booking, BookingStatus::Started, ['started_at' => now()], BookingStarted::class, guard: function (Booking $fresh) use ($early): void {
            if ($fresh->starts_at->gt(now()->addMinutes($early))) {
                throw BookingException::tooEarly(__('A booking can be started :minutes minutes before its start time at the earliest.', ['minutes' => $early]));
            }
        });
    }

    public function complete(Booking $booking): Booking
    {
        return $this->move($booking, BookingStatus::Completed, ['completed_at' => now()], BookingCompleted::class, guard: function (Booking $fresh): void {
            if ($fresh->starts_at->isFuture()) {
                throw BookingException::tooEarly();
            }
        });
    }

    public function noShow(Booking $booking): Booking
    {
        return $this->move($booking, BookingStatus::NoShow, [], BookingNoShow::class, guard: function (Booking $fresh): void {
            if ($fresh->starts_at->isFuture()) {
                throw BookingException::tooEarly();
            }
        });
    }

    /** Void or refund the money of a cancelled or rejected online booking. Never throws: a failure is retried later. */
    public function release(Booking $booking): Booking
    {
        if ($booking->release_pending) {
            app(BookingPayments::class)->release($booking);
        }

        return $booking->fresh();
    }

    private function cancelNow(Booking $booking, string $by, ?string $reason): Booking
    {
        $hours = (int) config('bookings.cancel_free_hours', 24);

        $booking = $this->move($booking, BookingStatus::Cancelled, $this->cancelAttrs($by, $reason, $booking), BookingCancelled::class, guard: function (Booking $fresh) use ($by, $hours): void {
            if ($by === Booking::CANCELLED_BY_CUSTOMER && $fresh->status === BookingStatus::Accepted && $fresh->starts_at->lt(now()->addHours($hours))) {
                throw BookingException::cancelWindowClosed($hours);
            }
        });

        return $this->release($booking);
    }

    /** @return array<string, mixed> */
    private function cancelAttrs(string $by, ?string $reason, Booking $booking): array
    {
        return ['cancelled_by' => $by, 'reason' => $reason, 'cancelled_at' => now(), 'hold_expires_at' => null, 'release_pending' => $booking->isOnline()];
    }

    /**
     * Create the payment for a held booking, outside the transaction; a clear refusal cancels the hold (502). A gateway
     * that did not answer does not throw (payments 0.10.0): the booking keeps its hold with the payment in doubt
     * (`payment.in_doubt` in the API), payments looks the charge up, and a success after the hold ran out goes through
     * settleLatePayment.
     */
    private function startPayment(Booking $booking): Booking
    {
        try {
            app(BookingPayments::class)->start($booking->load('provider', 'customer'));
        } catch (Throwable $e) {
            $this->cancelByPayment($booking, 'payment_failed');

            throw $e instanceof BookingException ? $e : BookingException::paymentUnavailable(__('The payment could not be started. Try again.'));
        }

        return $booking->fresh();
    }

    private function splitting(): bool
    {
        return in_array(config('payments.split'), ['on', true, 'true', '1'], true);
    }

    private function platformPart(Provider $provider, Money $net, Money $total): int
    {
        if (! $this->splitting()) {
            return 0;
        }

        if (blank($provider->gateway_destination_id)) {
            throw BookingException::invalid('BOOKING_PROVIDER_NO_PAYMENT_DESTINATION', __('This provider cannot take online payments yet.'));
        }

        // The commission is before VAT; the platform's part is the commission plus the VAT on it, so the provider's
        // share is the price minus both (200.00 net at 10%: commission 20.00, VAT 3.00, the provider gets 23.00 less).
        $commission = min($this->commission->platformPart($provider, $net, $total)->minor, $net->minor);
        $vat        = VatLine::fromNet(Money::ofMinor($commission, $net->currency), (string) config('project.vat_rate', '0'))->vat->minor;

        return min($commission + $vat, $total->minor);
    }

    private function assertCan(Booking $booking, BookingStatus $to): void
    {
        if (! $booking->status->canMoveTo($to)) {
            throw BookingException::illegalMove($booking->status, $to);
        }
    }

    /**
     * Move a booking under a row lock, refusing an illegal move with 409, and fire the event after commit.
     *
     * @param  array<string, mixed>  $attrs
     * @param  class-string  $event
     * @param  (callable(Booking): void)|null  $guard  extra rule, run on the locked row
     */
    private function move(Booking $booking, BookingStatus $to, array $attrs, string $event, ?callable $guard = null, ?BookingStatus $onlyFrom = null): Booking
    {
        return DB::transaction(function () use ($booking, $to, $attrs, $event, $guard, $onlyFrom): Booking {
            $fresh = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();

            if (($onlyFrom !== null && $fresh->status !== $onlyFrom) || ! $fresh->status->canMoveTo($to)) {
                throw BookingException::illegalMove($fresh->status, $to);
            }

            if ($guard !== null) {
                $guard($fresh);
            }

            $fresh->forceFill($attrs + ['status' => $to])->save();
            event(new $event($fresh));

            return $fresh;
        });
    }
}
