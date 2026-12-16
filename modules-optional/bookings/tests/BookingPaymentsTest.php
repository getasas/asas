<?php

declare(strict_types=1);

namespace Modules\Bookings\Tests;

use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Modules\Bookings\BookingsServiceProvider;
use Modules\Bookings\Contracts\ServiceDiscount;
use Modules\Bookings\Contracts\ServicePricing;
use Modules\Bookings\Events\BookingRequested;
use Modules\Bookings\Exceptions\BookingsMisconfigured;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Ledger\Ledger;
use Modules\Ledger\Platform;
use Modules\Ledger\Support\VatLine;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentDestination;
use Modules\Providers\Models\Provider;
use Tests\TestCase;

/** Online payment with the stub gateway: hold, authorize or pay, accept, void, refund, expiry, retries, split. */
final class BookingPaymentsTest extends TestCase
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

        $booking = Booking::query()->findOrFail($id);
        $payment = Payment::query()->where('reference', "booking:{$id}")->firstOrFail();

        $this->assertSame(11500, $payment->amount);

        return [$booking, $payment];
    }

    private function gateway(Payment $payment, array $meta): void
    {
        $payment->forceFill(['meta' => array_merge($payment->meta ?? [], $meta)])->save();
    }

    private function show($customer, Booking $booking)
    {
        return $this->api('GET', "/client/bookings/{$booking->id}", $customer);
    }

    public function test_an_online_booking_holds_the_slot_and_becomes_requested_when_the_payment_is_authorized(): void
    {
        Event::fake([BookingRequested::class]);
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();

        [$booking, $payment] = $this->online($customer, $provider, $service);

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNotNull($booking->hold_expires_at);
        $this->book($this->client(), $provider, [$service->id], $this->at(self::DAY, '10:00'))->assertStatus(409); // held
        Event::assertNotDispatched(BookingRequested::class);

        $this->show($customer, $booking)->assertOk()->assertJsonPath('data.status', 'awaiting_payment'); // nothing yet

        $this->gateway($payment, ['stub_status' => 'authorized']);
        $this->show($customer, $booking)->assertOk()->assertJsonPath('data.status', 'requested');
        Event::assertDispatchedTimes(BookingRequested::class, 1);

        $this->show($customer, $booking)->assertOk(); // idempotent
        Event::assertDispatchedTimes(BookingRequested::class, 1);
    }

    public function test_accepting_captures_the_authorized_payment(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();
        [$booking, $payment]          = $this->online($customer, $provider, $service);
        $this->gateway($payment, ['stub_status' => 'authorized']);
        $this->show($customer, $booking)->assertOk();

        $this->api('POST', "/provider/{$provider->id}/bookings/{$booking->id}/accept", $owner)->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
    }

    public function test_a_refused_capture_leaves_the_booking_requested(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();
        [$booking, $payment]          = $this->online($customer, $provider, $service);
        $this->gateway($payment, ['stub_status' => 'authorized', 'stub_capture' => 'refused']);
        $this->show($customer, $booking)->assertOk();

        $this->api('POST', "/provider/{$provider->id}/bookings/{$booking->id}/accept", $owner)->assertStatus(502);

        $this->assertSame('requested', $booking->refresh()->status->value);
        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status);
    }

    public function test_rejecting_or_cancelling_before_capture_voids_the_authorization(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();

        [$a, $pa] = $this->online($customer, $provider, $service, '10:00');
        [$b, $pb] = $this->online($customer, $provider, $service, '12:00');
        foreach ([$pa, $pb] as $p) {
            $this->gateway($p, ['stub_status' => 'authorized']);
        }
        $this->show($customer, $a);
        $this->show($customer, $b);

        $this->api('POST', "/provider/{$provider->id}/bookings/{$a->id}/reject", $owner, ['reason' => 'busy'])->assertOk();
        $this->api('POST', "/client/bookings/{$b->id}/cancel", $customer)->assertOk();

        $this->assertSame(PaymentStatus::Voided, $pa->refresh()->status);
        $this->assertSame(PaymentStatus::Voided, $pb->refresh()->status);
        $this->assertFalse($a->refresh()->release_pending);
        $this->assertFalse($b->refresh()->release_pending);
    }

    public function test_with_automatic_capture_a_paid_booking_is_refunded_on_reject_and_on_late_cancel(): void
    {
        config(['payments.capture' => 'auto']);
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();
        [$booking, $payment]          = $this->online($customer, $provider, $service);
        $this->gateway($payment, ['stub_status' => 'paid']);
        $this->show($customer, $booking)->assertOk()->assertJsonPath('data.status', 'requested');

        $this->api('POST', "/provider/{$provider->id}/bookings/{$booking->id}/accept", $owner)->assertOk(); // already paid: nothing to capture
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);

        $this->api('POST', "/provider/{$provider->id}/bookings/{$booking->id}/cancel", $owner, ['reason' => 'sick'])->assertOk();

        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
        $this->assertFalse($booking->refresh()->release_pending);
    }

    public function test_a_failed_payment_cancels_the_booking_and_frees_the_slot(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        [$booking, $payment]    = $this->online($customer, $provider, $service);

        $this->gateway($payment, ['stub_status' => 'failed']);
        $this->show($customer, $booking)->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancelled_by', 'system')->assertJsonPath('data.reason', 'payment_failed');

        $this->book($this->client(), $provider, [$service->id], $this->at(self::DAY, '10:00'))->assertCreated();
    }

    public function test_an_unpaid_hold_expires_by_the_command_and_a_late_payment_is_voided_with_late_payment_refund(): void
    {
        config(['bookings.late_payment' => 'refund']); // the default (restore) is LatePaymentTest
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        [$booking, $payment]    = $this->online($customer, $provider, $service);

        Artisan::call('bookings:sync-payments');
        $this->assertSame('awaiting_payment', $booking->refresh()->status->value); // still inside the hold

        Carbon::setTestNow(now()->addMinutes(20));
        Artisan::call('bookings:sync-payments');
        $this->assertSame('cancelled', $booking->refresh()->status->value);
        $this->assertSame('payment_expired', $booking->reason);
        $this->assertSame('system', $booking->cancelled_by);

        // the customer authorizes after the hold ran out: the money is given back, never kept
        $this->gateway($payment, ['stub_status' => 'authorized']);
        $this->assertTrue($booking->refresh()->release_pending);
        Artisan::call('bookings:sync-payments');

        $this->assertSame(PaymentStatus::Voided, $payment->refresh()->status);
        $this->assertFalse($booking->refresh()->release_pending);
    }

    public function test_a_payment_that_lands_just_as_the_hold_runs_out_still_wins(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        [$booking, $payment]    = $this->online($customer, $provider, $service);

        Carbon::setTestNow(now()->addMinutes(20));
        $this->gateway($payment, ['stub_status' => 'authorized']);
        Artisan::call('bookings:sync-payments');

        $this->assertSame('requested', $booking->refresh()->status->value);
    }

    public function test_a_failed_void_keeps_the_flag_and_the_command_retries(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();
        [$booking, $payment]          = $this->online($customer, $provider, $service);
        $this->gateway($payment, ['stub_status' => 'authorized', 'stub_capture' => 'timeout']);
        $this->show($customer, $booking);

        $this->api('POST', "/provider/{$provider->id}/bookings/{$booking->id}/reject", $owner, ['reason' => 'busy'])->assertOk(); // the booking moves anyway
        $this->assertSame('rejected', $booking->refresh()->status->value);
        $this->assertTrue($booking->release_pending);

        $this->gateway($payment->refresh(), ['stub_capture' => 'ok']);
        $this->assertSame(0, Artisan::call('bookings:sync-payments'));

        $this->assertSame(PaymentStatus::Voided, $payment->refresh()->status);
        $this->assertFalse($booking->refresh()->release_pending);
    }

    public function test_no_show_keeps_the_money(): void
    {
        config(['payments.capture' => 'auto']);
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();
        [$booking, $payment]          = $this->online($customer, $provider, $service);
        $this->gateway($payment, ['stub_status' => 'paid']);
        $this->show($customer, $booking);
        $this->api('POST', "/provider/{$provider->id}/bookings/{$booking->id}/accept", $owner)->assertOk();

        Carbon::setTestNow('2026-12-18 08:00:00');
        $this->api('POST', "/provider/{$provider->id}/bookings/{$booking->id}/no-show", $owner)->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
    }

    public function test_split_needs_the_provider_destination_and_takes_the_platform_commission(): void
    {
        config(['payments.split' => 'on', 'bookings.commission_percent' => '10']);
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();

        $this->book($customer, $provider, [$service->id], $this->at(self::DAY, '10:00'))->assertStatus(422)->assertJsonPath('data.error_code', 'BOOKING_PROVIDER_NO_PAYMENT_DESTINATION');

        $provider->forceFill(['gateway_destination_id' => 'dest_1'])->save();
        $id = $this->book($customer, $provider, [$service->id], $this->at(self::DAY, '10:00'))->assertCreated()->json('data.id');

        $booking = Booking::query()->findOrFail($id);
        $this->assertSame(1150, $booking->commission_minor); // 10% of the net 100.00 plus 15% VAT on it
        $this->assertNotNull($booking->payment_reference);
    }

    public function test_the_commission_is_computed_on_the_discounted_net(): void
    {
        config(['payments.split' => 'on', 'bookings.commission_percent' => '10']);
        $this->app->instance(ServicePricing::class, new class implements ServicePricing
        {
            public function quote(Provider $provider, Collection $services, CarbonInterface $now): array
            {
                return $services->map(fn ($s) => new ServiceDiscount(2500, 'test:1'))->all();
            }

            public function redeem(Booking $booking, array $quote, CarbonInterface $now): void {}
        });
        [$provider, , $service] = $this->bookableProvider();
        $provider->forceFill(['gateway_destination_id' => 'dest_1'])->save();

        $id = $this->book($this->client(), $provider, [$service->id], $this->at(self::DAY, '10:00'))->assertCreated()->json('data.id');

        // net 100.00 - 25.00 = 75.00: commission 10% = 7.50, VAT 15% on it 1.125 (rounds to 1.13): the platform's part is 8.63
        $this->assertSame(863, Booking::query()->findOrFail($id)->commission_minor);
    }

    /** Lead, 2026-12-09: the rate is applied before VAT; the VAT on the commission comes out of the provider's share. */
    public function test_the_commission_is_before_vat_and_the_vat_on_it_comes_out_of_the_providers_share(): void
    {
        config(['payments.split' => 'on', 'payments.capture' => 'auto', 'bookings.commission_percent' => '10']);
        [$provider, $owner, $service] = $this->bookableProvider();
        $provider->forceFill(['gateway_destination_id' => 'dest_1'])->save();
        $customer            = $this->client();
        [$booking, $payment] = $this->online($customer, $provider, $service);

        // Price 100.00 net, VAT 15.00, customer pays 115.00. Commission 10% of the net = 10.00, VAT on it 1.50.
        // (Before the fix the platform part was 10.00 gross, posted as commission 8.70 and VAT 1.30.)
        $this->assertSame(1150, $booking->commission_minor);
        $this->assertSame(10350, $payment->splits()->firstOrFail()->amount); // the provider: 115.00 - 11.50

        $this->gateway($payment, ['stub_status' => 'paid']);
        $this->show($customer, $booking)->assertOk()->assertJsonPath('data.status', 'requested');

        $ledger = app(Ledger::class);
        $dest   = PaymentDestination::query()->where('destination', 'dest_1')->firstOrFail();
        $minor  = fn ($owner, string $type): int => $ledger->balance($owner, $type, 'SAR')->minor;
        $plat   = new Platform;

        $this->assertSame(1000, $minor($plat, 'commission'));
        $this->assertSame(150, $minor($plat, 'vat_payable'));
        $this->assertSame(10350, $minor($dest, 'earnings'));
        $this->assertSame(11500, $minor($plat, 'receivable'));

        // A refund reverses all of it.
        $this->api('POST', "/provider/{$provider->id}/bookings/{$booking->id}/cancel", $owner, ['reason' => 'sick'])->assertOk();

        $this->assertSame(0, $minor($plat, 'commission'));
        $this->assertSame(0, $minor($plat, 'vat_payable'));
        // The gateway takes the provider's share back from its wallet: its earnings go to zero, it owes nothing.
        $this->assertSame(0, $minor($dest, 'earnings'));
        $this->assertSame(0, $minor($dest, 'provider_owes'));
        $this->assertSame(0, $minor($plat, 'receivable'));
        $this->assertSame(0, $minor($plat, 'refunds'));
    }

    public function test_the_platform_part_survives_the_gross_split_for_many_prices_and_rates(): void
    {
        // BookingFlow adds VAT to the commission; payments splits the platform's gross part back with fromGross.
        // The two roundings must agree: the VAT posted equals the VAT booked, to the minor unit.
        foreach (['15', '5', '7.5'] as $rate) {
            for ($commission = 1; $commission <= 3000; $commission++) {
                $vat   = VatLine::fromNet(Money::ofMinor($commission, 'SAR'), $rate)->vat->minor;
                $split = VatLine::fromGross(Money::ofMinor($commission + $vat, 'SAR'), $rate);

                $this->assertSame($vat, $split->vat->minor, "rate {$rate} commission {$commission}");
            }
        }
    }

    public function test_a_misconfigured_online_mode_is_refused_at_boot(): void
    {
        config(['bookings.payment' => 'sometimes']);

        $this->expectException(BookingsMisconfigured::class);
        app()->getProvider(BookingsServiceProvider::class)->boot();
    }
}
