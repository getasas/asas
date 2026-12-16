<?php

declare(strict_types=1);

namespace Modules\Bookings\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Modules\Bookings\Events\BookingLatePaymentRefunded;
use Modules\Bookings\Events\BookingRestored;
use Modules\Bookings\Listeners\HandlePaymentEvent;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentAuthorized;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentRefund;
use Modules\Providers\Models\Provider;
use Tests\TestCase;

/**
 * A payment that succeeds after the hold ran out and the system cancelled the booking (option late-payment, council
 * 2026-12-13-late-payment): restored when it can still take place, otherwise refunded; decided once. Stub gateway.
 * The clock is frozen on Monday 2026-12-14 09:00 in Riyadh; the hold is 15 minutes.
 */
final class LatePaymentTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase;

    private const DAY = '2026-12-18';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootBookings();

        if (! class_exists(Payment::class)) {
            $this->markTestSkipped('The payments module is not installed.');
        }

        config([
            'bookings.payment'      => 'online',
            'bookings.late_payment' => 'restore',
            'payments.driver'       => 'stub',
            'payments.return_url'   => 'https://app.example.test/return',
            'payments.capture'      => 'manual',
            'payments.split'        => 'off',
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    /** @return array{0: Booking, 1: Payment} */
    private function online($customer, $provider, $service, string $time = '10:00', string $day = self::DAY): array
    {
        $id = $this->book($customer, $provider, [$service->id], $this->at($day, $time))->assertCreated()->json('data.id');

        return [Booking::query()->findOrFail($id), Payment::query()->where('reference', "booking:{$id}")->firstOrFail()];
    }

    /** The hold runs out (20 minutes later) and the minute command cancels the booking. */
    private function expire(Booking $booking, int $minutes = 20): void
    {
        Carbon::setTestNow(now()->addMinutes($minutes));
        Artisan::call('bookings:sync-payments');

        $this->assertSame('cancelled', $booking->refresh()->status->value);
        $this->assertSame('payment_expired', $booking->reason);
        $this->assertTrue($booking->release_pending);
    }

    /** The customer pays at the gateway after all; the minute command finds it. */
    private function paysLate(Payment $payment, string $status = 'authorized'): void
    {
        $payment->refresh()->forceFill(['meta' => array_merge($payment->meta ?? [], ['stub_status' => $status])])->save();
        Artisan::call('bookings:sync-payments');
    }

    public function test_a_late_payment_restores_the_booking_when_its_slot_is_still_free(): void
    {
        Event::fake([BookingRestored::class, BookingLatePaymentRefunded::class]);
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        [$booking, $payment]    = $this->online($customer, $provider, $service);

        $this->expire($booking);
        $this->paysLate($payment);

        $booking->refresh();
        $this->assertSame('requested', $booking->status->value);
        $this->assertSame(Booking::LATE_RESTORED, $booking->late_payment);
        $this->assertNotNull($booking->restored_at);
        $this->assertFalse($booking->release_pending, 'nothing may give the money back now');
        $this->assertNull($booking->cancelled_by);
        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status, 'kept, captured when the provider accepts');
        Event::assertDispatchedTimes(BookingRestored::class, 1);
        Event::assertNotDispatched(BookingLatePaymentRefunded::class);

        // it takes its slot again, and a second run changes nothing
        $this->book($this->client(), $provider, [$service->id], $this->at(self::DAY, '10:00'))->assertStatus(409);
        Artisan::call('bookings:sync-payments');
        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status);
        Event::assertDispatchedTimes(BookingRestored::class, 1);
    }

    public function test_the_webhook_event_and_the_minute_command_together_restore_once(): void
    {
        Event::fake([BookingRestored::class, BookingLatePaymentRefunded::class]);
        config(['payments.capture' => 'auto']);
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->expire($booking);
        $this->paysLate($payment, 'paid'); // the command moves the payment, its event restores, the command's own decision finds it done

        $listener = app(HandlePaymentEvent::class);
        $listener->handle(new PaymentAuthorized($payment->refresh())); // a repeated delivery
        Artisan::call('bookings:sync-payments');

        $this->assertSame('requested', $booking->refresh()->status->value);
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertSame(0, PaymentRefund::query()->count(), 'never refunded');
        Event::assertDispatchedTimes(BookingRestored::class, 1);
        Event::assertNotDispatched(BookingLatePaymentRefunded::class);
    }

    public function test_a_start_inside_the_lead_time_still_restores_while_it_is_in_the_future(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service, '10:30', '2026-12-14'); // 90 minutes ahead

        $this->expire($booking, 40); // now 50 minutes before the start: inside lead_hours (1), still in the future
        $this->paysLate($payment);

        $this->assertSame('requested', $booking->refresh()->status->value);
    }

    public function test_with_accept_auto_a_restored_booking_is_accepted_and_captured(): void
    {
        config(['bookings.accept' => 'auto']);
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->expire($booking);
        $this->paysLate($payment);

        $this->assertSame('accepted', $booking->refresh()->status->value);
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
    }

    public function test_a_late_payment_is_refunded_when_another_customer_took_the_slot(): void
    {
        Event::fake([BookingRestored::class, BookingLatePaymentRefunded::class]);
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->expire($booking);
        $this->online($this->client(), $provider, $service); // someone else holds 10:00 now
        $this->paysLate($payment);

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status->value);
        $this->assertSame(Booking::LATE_REFUNDED, $booking->late_payment);
        $this->assertFalse($booking->release_pending);
        $this->assertSame(PaymentStatus::Voided, $payment->refresh()->status);
        Event::assertDispatchedTimes(BookingLatePaymentRefunded::class, 1);
        Event::assertNotDispatched(BookingRestored::class);
    }

    public function test_a_paid_late_payment_is_refunded_once_when_the_time_has_passed(): void
    {
        config(['payments.capture' => 'auto']);
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service, '12:00', '2026-12-14'); // 09:00 UTC

        $this->expire($booking, 3 * 60 + 30); // 12:30 in Riyadh: the start has passed
        $this->paysLate($payment, 'paid');
        Artisan::call('bookings:sync-payments');

        $this->assertSame(Booking::LATE_REFUNDED, $booking->refresh()->late_payment);
        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
        $this->assertSame(1, PaymentRefund::query()->count());
    }

    public function test_a_late_payment_is_refunded_when_the_provider_is_suspended(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->expire($booking);
        $provider->forceFill(['status' => Provider::SUSPENDED])->save();
        $this->paysLate($payment);

        $this->assertSame(Booking::LATE_REFUNDED, $booking->refresh()->late_payment);
        $this->assertSame(PaymentStatus::Voided, $payment->refresh()->status);
    }

    public function test_a_customer_who_booked_again_with_the_provider_is_refunded_not_given_two_bookings(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        [$booking, $payment]    = $this->online($customer, $provider, $service);

        $this->expire($booking);
        $this->online($customer, $provider, $service, '11:00'); // told "cancelled", they booked another time
        $this->paysLate($payment);

        $this->assertSame('cancelled', $booking->refresh()->status->value);
        $this->assertSame(Booking::LATE_REFUNDED, $booking->late_payment);
        $this->assertSame(PaymentStatus::Voided, $payment->refresh()->status);
    }

    public function test_option_refund_always_gives_the_money_back(): void
    {
        config(['bookings.late_payment' => 'refund']);
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->expire($booking);
        $this->paysLate($payment);

        $this->assertSame('cancelled', $booking->refresh()->status->value);
        $this->assertSame(Booking::LATE_REFUNDED, $booking->late_payment);
        $this->assertSame(PaymentStatus::Voided, $payment->refresh()->status);
        $this->book($this->client(), $provider, [$service->id], $this->at(self::DAY, '10:00'))->assertCreated(); // the slot stays free
    }

    public function test_a_booking_the_customer_cancelled_is_never_restored(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        [$booking, $payment]    = $this->online($customer, $provider, $service);

        $this->api('POST', "/client/bookings/{$booking->id}/cancel", $customer)->assertOk();
        $this->paysLate($payment);

        $this->assertSame('cancelled', $booking->refresh()->status->value);
        $this->assertNull($booking->late_payment);
        $this->assertSame(PaymentStatus::Voided, $payment->refresh()->status);
    }

    public function test_a_gateway_that_does_not_answer_keeps_the_hold_and_tells_the_customer_not_to_pay_again(): void
    {
        Payment::creating(fn (Payment $p) => $p->meta = array_merge($p->meta ?? [], ['stub_create' => 'timeout']));
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();

        $response = $this->book($customer, $provider, [$service->id], $this->at(self::DAY, '10:00'))->assertCreated()
            ->assertJsonPath('data.status', 'awaiting_payment')->assertJsonPath('data.payment.in_doubt', true)->assertJsonPath('data.payment.redirect_url', null);
        $this->assertStringContainsString('do not pay again', (string) $response->json('message'));

        $id = $response->json('data.id');
        $this->api('GET', "/client/bookings/{$id}", $customer)->assertOk()->assertJsonPath('data.payment.in_doubt', true); // nothing found yet: still in doubt
        $this->assertSame(1, Payment::query()->count(), 'one payment for the booking, never a second');
    }

    public function test_an_in_doubt_charge_that_succeeds_after_the_hold_restores_the_booking(): void
    {
        Payment::creating(fn (Payment $p) => $p->meta = array_merge($p->meta ?? [], ['stub_create' => 'timeout_created']));
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);
        $this->assertTrue($payment->isInDoubt());

        $this->expire($booking); // the lookup finds the charge, still unpaid: the hold ends
        $this->assertFalse($payment->refresh()->isInDoubt());

        $this->paysLate($payment);

        $this->assertSame('requested', $booking->refresh()->status->value);
        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status);
    }
}
