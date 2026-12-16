<?php

declare(strict_types=1);

namespace Modules\Bookings\Tests;

use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Bookings\Events\BookingRequested;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentAuthorized;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;
use Tests\TestCase;

/** The payment events move a held booking at once (queue `sync` here); the show poll and the command are the nets. */
final class BookingPaymentEventsTest extends TestCase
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
            'bookings.payment'    => 'online',
            'queue.default'       => 'sync',
            'payments.driver'     => 'stub',
            'payments.currency'   => 'SAR',
            'payments.return_url' => 'https://app.example.test/return',
            'payments.capture'    => 'manual',
            'payments.split'      => 'off',
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    /** @return array{0: Booking, 1: Payment} */
    private function online($customer, $provider, $service, string $time = '10:00'): array
    {
        $id = $this->book($customer, $provider, [$service->id], $this->at(self::DAY, $time))->assertCreated()->assertJsonPath('data.status', 'awaiting_payment')->json('data.id');

        return [Booking::query()->findOrFail($id), Payment::query()->where('reference', "booking:{$id}")->firstOrFail()];
    }

    /** The gateway tells us (a signed stub webhook), exactly as in production; nobody opens the booking. */
    private function gatewaySays(Payment $payment, string $status, string $eventId): void
    {
        $body = json_encode(['id' => $eventId, 'payment' => $payment->gateway_reference, 'status' => $status]);

        $this->call('POST', '/api/v1/webhooks/payments/stub', [], [], [], $this->transformHeadersToServerVars([
            'x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key')),
            'Content-Type'     => 'application/json',
            'Accept'           => 'application/json',
        ]), $body)->assertOk();
    }

    public function test_an_authorized_payment_makes_the_booking_requested_without_anyone_opening_it(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->gatewaySays($payment, 'authorized', 'ev1');

        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status);
        $this->assertSame('requested', $booking->refresh()->status->value);
    }

    public function test_with_accept_auto_the_authorized_payment_is_captured_and_the_booking_accepted(): void
    {
        config(['bookings.accept' => 'auto']);
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->gatewaySays($payment, 'authorized', 'ev1');

        $this->assertSame('accepted', $booking->refresh()->status->value);
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
    }

    public function test_a_paid_payment_makes_the_booking_requested(): void
    {
        config(['payments.capture' => 'auto']);
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->gatewaySays($payment, 'paid', 'ev1');

        $this->assertSame('requested', $booking->refresh()->status->value);
    }

    public function test_a_failed_payment_cancels_the_booking_by_the_system(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->gatewaySays($payment, 'failed', 'ev1');

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status->value);
        $this->assertSame('system', $booking->cancelled_by);
        $this->assertSame('payment_failed', $booking->reason);
    }

    public function test_an_event_of_another_reference_changes_nothing(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        [$booking]              = $this->online($this->client(), $provider, $service);

        $other = app(PaymentService::class)->create(Money::ofMinor(5000, 'SAR'), 'shop-order-1', $this->client());
        $other->forceFill(['status' => PaymentStatus::Authorized])->save();
        event(new PaymentAuthorized($other));

        $this->assertSame('awaiting_payment', $booking->refresh()->status->value);
    }

    public function test_an_event_for_a_booking_no_longer_awaiting_payment_changes_nothing(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        [$booking, $payment]          = $this->online($this->client(), $provider, $service);
        $this->gatewaySays($payment, 'authorized', 'ev1');
        $this->api('POST', "/provider/{$provider->id}/bookings/{$booking->id}/reject", $owner, ['reason' => 'busy'])->assertOk();

        $this->assertSame('rejected', $booking->refresh()->status->value);
        $this->assertSame(PaymentStatus::Voided, $payment->refresh()->status);

        event(new PaymentAuthorized($payment));
        event(new PaymentFailed($payment));

        $this->assertSame('rejected', $booking->refresh()->status->value);
    }

    public function test_a_late_failed_event_cannot_cancel_a_booking_whose_payment_is_secured(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);
        $payment->forceFill(['status' => PaymentStatus::Authorized])->save();

        event(new PaymentFailed($payment)); // out of order: our own table says authorized

        $this->assertSame('requested', $booking->refresh()->status->value);
    }

    public function test_the_event_twice_moves_the_booking_once(): void
    {
        Event::fake([BookingRequested::class]);
        [$provider, , $service] = $this->bookableProvider();
        [$booking, $payment]    = $this->online($this->client(), $provider, $service);

        $this->gatewaySays($payment, 'authorized', 'ev1');
        event(new PaymentAuthorized($payment->refresh()));
        $this->gatewaySays($payment, 'authorized', 'ev2');

        $this->assertSame('requested', $booking->refresh()->status->value);
        Event::assertDispatchedTimes(BookingRequested::class, 1);
    }

    public function test_the_show_poll_still_settles_a_booking_when_the_event_was_lost(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        [$booking, $payment]    = $this->online($customer, $provider, $service);

        // the gateway changed its answer but no webhook arrived (nothing fired)
        $payment->forceFill(['meta' => array_merge($payment->meta ?? [], ['stub_status' => 'authorized'])])->save();

        $this->api('GET', "/client/bookings/{$booking->id}", $customer)->assertOk()->assertJsonPath('data.status', 'requested');
    }
}
