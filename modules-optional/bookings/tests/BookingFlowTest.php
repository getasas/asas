<?php

declare(strict_types=1);

namespace Modules\Bookings\Tests;

use App\Support\Modules\AccountEraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\Bookings\Events\BookingAccepted;
use Modules\Bookings\Events\BookingCancelled;
use Modules\Bookings\Events\BookingCompleted;
use Modules\Bookings\Events\BookingNoShow;
use Modules\Bookings\Events\BookingRejected;
use Modules\Bookings\Events\BookingRequested;
use Modules\Bookings\Events\BookingStarted;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingDayOff;
use Modules\Bookings\Models\BookingHour;
use Modules\Bookings\Models\BookingProviderSetting;
use Modules\Bookings\Testing\BookingsHelpers;
use Tests\TestCase;

/** Bookings without online payment (at-venue): slots, booking, the state machine, who may do what, the cancel window. */
final class BookingFlowTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase;

    private const TOMORROW = '2026-12-15';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootBookings();
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    public function test_the_client_lists_services_and_free_slots_for_a_date(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();

        $this->api('GET', "/client/bookings/services?provider_id={$provider->id}", $customer)->assertOk()
            ->assertJsonPath('data.0.price.minor', 10000)->assertJsonPath('data.0.price.amount', '100.00');

        $slots = $this->api('GET', "/client/bookings/slots?provider_id={$provider->id}&date=".self::TOMORROW."&service_ids[]={$service->id}", $customer)->assertOk();
        $slots->assertJsonPath('data.timezone', 'Asia/Riyadh')->assertJsonPath('data.duration_minutes', 60);
        $this->assertSame($this->at(self::TOMORROW, '09:00'), $slots->json('data.slots.0'));
        $this->assertCount(15, $slots->json('data.slots')); // 09:00 to 16:00 every 30 minutes
    }

    public function test_a_booking_keeps_a_copy_of_the_service_with_vat_per_line_and_utc_times(): void
    {
        [$provider, , $a] = $this->bookableProvider(price: 3333, minutes: 30);
        $b                = $this->service($provider, 3333, 30, 'تنظيف');
        $customer         = $this->client();

        $res = $this->book($customer, $provider, [$a->id, $b->id], $this->at(self::TOMORROW, '10:00'), ['notes' => 'ok'])->assertCreated();

        $res->assertJsonPath('data.status', 'requested')->assertJsonPath('data.duration_minutes', 60)
            ->assertJsonPath('data.subtotal.minor', 6666)->assertJsonPath('data.vat.minor', 1000)->assertJsonPath('data.total.minor', 7666)
            ->assertJsonPath('data.items.0.vat.minor', 500)->assertJsonPath('data.total.amount', '76.66')
            ->assertJsonPath('data.starts_at', $this->at(self::TOMORROW, '10:00'));

        $booking = Booking::query()->firstOrFail();
        $this->assertSame('2026-12-15 07:00:00', $booking->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('at-venue', $booking->payment_mode);

        $a->forceFill(['price_minor' => 99999])->save(); // later edits never rewrite the booking
        $this->assertSame(3333, $booking->items()->first()->price_minor);
    }

    public function test_a_taken_slot_is_gone_and_another_customer_gets_409(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $first                  = $this->client();
        $other                  = $this->client();

        $this->book($first, $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->assertCreated();

        $this->book($other, $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->assertStatus(409)->assertJsonPath('data.error_code', 'BOOKING_SLOT_UNAVAILABLE');
        $this->book($other, $provider, [$service->id], $this->at(self::TOMORROW, '10:30'))->assertStatus(409); // overlaps the hour
        $this->book($other, $provider, [$service->id], $this->at(self::TOMORROW, '11:00'))->assertCreated();  // back to back is fine

        $slots = $this->api('GET', "/client/bookings/slots?provider_id={$provider->id}&date=".self::TOMORROW."&service_ids[]={$service->id}", $other)->json('data.slots');
        $this->assertNotContains($this->at(self::TOMORROW, '10:00'), $slots);
        $this->assertContains($this->at(self::TOMORROW, '12:00'), $slots);
    }

    public function test_capacity_two_lets_two_customers_book_the_same_time(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        BookingProviderSetting::query()->forceCreate(['provider_id' => $provider->id, 'capacity' => 2]);

        $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->assertCreated();
        $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->assertCreated();
        $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->assertStatus(409);
    }

    public function test_times_outside_the_hours_off_the_grid_in_the_past_or_on_a_day_off_are_refused(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        BookingDayOff::query()->forceCreate(['provider_id' => $provider->id, 'date' => '2026-12-16', 'reason' => 'holiday']);

        foreach ([$this->at(self::TOMORROW, '08:00'), $this->at(self::TOMORROW, '10:15'), $this->at(self::TOMORROW, '16:30'), $this->at('2026-12-13', '10:00'), $this->at('2026-12-16', '10:00'), $this->at('2026-12-14', '09:30')] as $time) {
            $this->book($customer, $provider, [$service->id], $time)->assertStatus(409);
        }

        $this->api('GET', "/client/bookings/slots?provider_id={$provider->id}&date=2026-12-16&service_ids[]={$service->id}", $customer)->assertOk()->assertJsonPath('data.slots', []);
    }

    public function test_services_of_another_provider_or_inactive_ones_cannot_be_booked(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        [, , $foreign]          = $this->bookableProvider();
        $inactive               = $this->service($provider);
        $inactive->forceFill(['is_active' => false])->save();
        $customer = $this->client();

        foreach ([[$foreign->id], [$inactive->id], [$service->id, 999999], []] as $ids) {
            $this->book($customer, $provider, $ids, $this->at(self::TOMORROW, '10:00'))->assertStatus(422);
        }
    }

    public function test_the_provider_accepts_starts_and_completes_and_each_event_fires_once(): void
    {
        Event::fake([BookingRequested::class, BookingAccepted::class, BookingStarted::class, BookingCompleted::class]);
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();
        $id                           = $this->book($customer, $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');
        $p                            = "/provider/{$provider->id}/bookings/{$id}";

        $this->api('POST', "{$p}/start", $owner)->assertStatus(409)->assertJsonPath('data.error_code', 'BOOKING_ILLEGAL_TRANSITION'); // not accepted yet
        $this->api('POST', "{$p}/accept", $owner)->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->api('POST', "{$p}/accept", $owner)->assertStatus(409); // twice
        // 10:00 in Riyadh is 07:00 UTC; the clock stands at 06:00 UTC the day before: far too early to start.
        $this->api('POST', "{$p}/start", $owner)->assertStatus(422)->assertJsonPath('data.error_code', 'BOOKING_TOO_EARLY');

        Carbon::setTestNow('2026-12-15 06:20:00'); // 40 minutes before the start: outside the 30 minute window
        $this->api('POST', "{$p}/start", $owner)->assertStatus(422)->assertJsonPath('data.error_code', 'BOOKING_TOO_EARLY');

        Carbon::setTestNow('2026-12-15 06:35:00'); // 25 minutes before: inside the window
        $this->api('POST', "{$p}/start", $owner)->assertOk()->assertJsonPath('data.status', 'started');
        $this->api('POST', "{$p}/complete", $owner)->assertStatus(422)->assertJsonPath('data.error_code', 'BOOKING_TOO_EARLY'); // not before the start time

        Carbon::setTestNow('2026-12-15 07:05:00');
        $this->api('POST', "{$p}/complete", $owner)->assertOk()->assertJsonPath('data.status', 'completed');
        $this->api('POST', "{$p}/cancel", $owner, ['reason' => 'x'])->assertStatus(409); // final

        Event::assertDispatchedTimes(BookingRequested::class, 1);
        Event::assertDispatchedTimes(BookingAccepted::class, 1);
        Event::assertDispatchedTimes(BookingStarted::class, 1);
        Event::assertDispatchedTimes(BookingCompleted::class, 1);
    }

    public function test_the_start_window_is_the_option_and_zero_means_not_before_the_start_time(): void
    {
        config(['bookings.start_early_minutes' => 0]);
        [$provider, $owner, $service] = $this->bookableProvider();
        $id                           = $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');
        $p                            = "/provider/{$provider->id}/bookings/{$id}";
        $this->api('POST', "{$p}/accept", $owner)->assertOk();

        Carbon::setTestNow('2026-12-15 06:59:00');
        $this->api('POST', "{$p}/start", $owner)->assertStatus(422)->assertJsonPath('data.error_code', 'BOOKING_TOO_EARLY');

        Carbon::setTestNow('2026-12-15 07:00:00');
        $this->api('POST', "{$p}/start", $owner)->assertOk()->assertJsonPath('data.status', 'started');
    }

    public function test_a_created_service_shows_its_stored_defaults_not_nulls(): void
    {
        [$provider, $owner] = $this->bookableProvider();

        $this->api('POST', "/provider/{$provider->id}/booking-services", $owner, ['name_ar' => 'قص', 'duration_minutes' => 30, 'price' => '50.00'])
            ->assertCreated()->assertJsonPath('data.is_active', true)->assertJsonPath('data.sort_order', 0);
    }

    public function test_a_reminder_time_is_written_for_a_reader_in_the_booking_timezone(): void
    {
        $this->assertSame('Tue 15 Dec 2026, 10:00', \Modules\Bookings\Support\Present::readable(Carbon::parse('2026-12-15 07:00:00', 'UTC')));
    }

    public function test_accept_auto_accepts_at_once_and_fires_both_events(): void
    {
        Event::fake([BookingRequested::class, BookingAccepted::class]);
        config(['bookings.accept' => 'auto']);
        [$provider, , $service] = $this->bookableProvider();

        $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->assertCreated()->assertJsonPath('data.status', 'accepted');

        Event::assertDispatched(BookingRequested::class);
        Event::assertDispatched(BookingAccepted::class);
    }

    public function test_rejecting_needs_a_reason_frees_the_slot_and_fires_the_event(): void
    {
        Event::fake([BookingRejected::class]);
        [$provider, $owner, $service] = $this->bookableProvider();
        $id                           = $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');
        $p                            = "/provider/{$provider->id}/bookings/{$id}";

        $this->api('POST', "{$p}/reject", $owner, [])->assertStatus(422);
        $this->api('POST', "{$p}/reject", $owner, ['reason' => 'Fully booked'])->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reason', 'Fully booked');
        Event::assertDispatched(BookingRejected::class);

        $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->assertCreated(); // the slot is free again
    }

    public function test_the_customer_cancels_freely_before_acceptance_and_inside_the_window_after_it(): void
    {
        Event::fake([BookingCancelled::class]);
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();

        // requested: always free, even an hour before
        $soon = $this->book($customer, $provider, [$service->id], $this->at('2026-12-14', '11:00'))->json('data.id');
        $this->api('POST', "/client/bookings/{$soon}/cancel", $customer, ['reason' => 'changed my mind'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancelled_by', 'customer');

        // accepted and inside 24 hours: refused
        $near = $this->book($customer, $provider, [$service->id], $this->at('2026-12-14', '15:00'))->json('data.id');
        $this->api('POST', "/provider/{$provider->id}/bookings/{$near}/accept", $owner)->assertOk();
        $this->api('POST', "/client/bookings/{$near}/cancel", $customer)->assertStatus(403)->assertJsonPath('data.error_code', 'BOOKING_CANCEL_WINDOW_CLOSED');

        // accepted and far away: allowed
        $far = $this->book($customer, $provider, [$service->id], $this->at('2026-12-18', '10:00'))->json('data.id');
        $this->api('POST', "/provider/{$provider->id}/bookings/{$far}/accept", $owner)->assertOk();
        $this->api('POST', "/client/bookings/{$far}/cancel", $customer)->assertOk();

        // the provider and the admin may cancel at any time, with a reason
        $this->api('POST', "/provider/{$provider->id}/bookings/{$near}/cancel", $owner, ['reason' => 'sick'])->assertOk()->assertJsonPath('data.cancelled_by', 'provider');
        Event::assertDispatchedTimes(BookingCancelled::class, 3);
    }

    public function test_cancel_free_hours_is_an_option(): void
    {
        config(['bookings.cancel_free_hours' => 0]);
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();
        $id                           = $this->book($customer, $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');
        $this->api('POST', "/provider/{$provider->id}/bookings/{$id}/accept", $owner)->assertOk();

        $this->api('POST', "/client/bookings/{$id}/cancel", $customer)->assertOk();
    }

    public function test_a_customer_cannot_see_or_cancel_another_customers_booking(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $id                     = $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');
        $stranger               = $this->client();

        $this->api('GET', "/client/bookings/{$id}", $stranger)->assertNotFound();
        $this->api('POST', "/client/bookings/{$id}/cancel", $stranger)->assertNotFound();
    }

    public function test_no_show_only_after_the_start_time(): void
    {
        Event::fake([BookingNoShow::class]);
        [$provider, $owner, $service] = $this->bookableProvider();
        $id                           = $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');
        $p                            = "/provider/{$provider->id}/bookings/{$id}";
        $this->api('POST', "{$p}/accept", $owner)->assertOk();

        $this->api('POST', "{$p}/no-show", $owner)->assertStatus(422)->assertJsonPath('data.error_code', 'BOOKING_TOO_EARLY');

        Carbon::setTestNow('2026-12-15 08:00:00'); // 11:00 in Riyadh, an hour after the start
        $this->api('POST', "{$p}/no-show", $owner)->assertOk()->assertJsonPath('data.status', 'no_show');
        Event::assertDispatched(BookingNoShow::class);
    }

    public function test_staff_do_the_day_to_day_work_but_only_owner_and_manager_manage_services_and_schedule(): void
    {
        $staff                        = $this->client();
        $manager                      = $this->client();
        [$provider, $owner, $service] = $this->bookableProvider(['staff' => $staff, 'manager' => $manager]);
        $id                           = $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');
        $p                            = "/provider/{$provider->id}";

        $this->api('GET', "{$p}/bookings", $staff)->assertOk()->assertJsonPath('data.meta.total', 1);
        $this->api('POST', "{$p}/bookings/{$id}/accept", $staff)->assertOk();

        $new = ['name_ar' => 'صبغة', 'duration_minutes' => 90, 'price' => '250.50'];
        $this->api('POST', "{$p}/booking-services", $staff, $new)->assertStatus(403);
        $this->api('PUT', "{$p}/booking-schedule", $staff, ['hours' => []])->assertStatus(403);

        $this->api('POST', "{$p}/booking-services", $manager, $new)->assertCreated()->assertJsonPath('data.price.minor', 25050);
        $this->api('POST', "{$p}/booking-services", $owner, $new)->assertCreated();
        $this->api('GET', "{$p}/booking-services", $this->client())->assertNotFound(); // not a member
    }

    public function test_a_provider_sees_only_its_own_bookings(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        [$other, $otherOwner]         = $this->bookableProvider();
        $id                           = $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');

        $this->api('GET', "/provider/{$other->id}/bookings/{$id}", $otherOwner)->assertNotFound();
        $this->api('POST', "/provider/{$other->id}/bookings/{$id}/accept", $otherOwner)->assertNotFound();
        $this->api('GET', "/provider/{$provider->id}/bookings/{$id}", $owner)->assertOk();
    }

    public function test_the_schedule_replaces_hours_and_days_off_and_refuses_overlaps(): void
    {
        [$provider, $owner] = $this->bookableProvider();
        $p                  = "/provider/{$provider->id}/booking-schedule";

        $this->api('PUT', $p, $owner, ['hours' => [['weekday' => 2, 'opens' => '09:00', 'closes' => '12:00'], ['weekday' => 2, 'opens' => '11:00', 'closes' => '14:00']]])->assertStatus(422);
        $this->api('PUT', $p, $owner, ['hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '09:00']]])->assertStatus(422);

        $this->api('PUT', $p, $owner, [
            'hours'    => [['weekday' => 2, 'opens' => '09:00', 'closes' => '12:00'], ['weekday' => 2, 'opens' => '13:00', 'closes' => '15:00']],
            'days_off' => [['date' => '2026-12-22', 'reason' => 'trip']], 'capacity' => 3,
        ])->assertOk()->assertJsonPath('data.capacity', 3)->assertJsonCount(2, 'data.hours')->assertJsonPath('data.days_off.0.date', '2026-12-22');

        $this->assertSame(2, BookingHour::query()->where('provider_id', $provider->id)->count());
    }

    public function test_the_admin_lists_filters_shows_and_cancels(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        $id                     = $this->book($customer, $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');
        $this->book($this->client(), $provider, [$service->id], $this->at(self::TOMORROW, '12:00'))->assertCreated();
        $admin = $this->staff(['admin.bookings.index', 'admin.bookings.show', 'admin.bookings.cancel']);

        $this->api('GET', '/admin/bookings', $admin)->assertOk()->assertJsonPath('data.meta.total', 2);
        $this->api('GET', "/admin/bookings?customer_id={$customer->id}&status=requested&from=2026-12-15&to=2026-12-15", $admin)->assertOk()->assertJsonPath('data.meta.total', 1);
        $this->api('GET', "/admin/bookings/{$id}", $admin)->assertOk()->assertJsonPath('data.customer.id', $customer->id);

        $this->api('POST', "/admin/bookings/{$id}/cancel", $admin, [])->assertStatus(422);
        $this->api('POST', "/admin/bookings/{$id}/cancel", $admin, ['reason' => 'policy'])->assertOk()->assertJsonPath('data.cancelled_by', 'admin');

        $this->api('GET', '/admin/bookings', $this->staff([]))->assertStatus(403); // no permission
        $this->api('GET', '/admin/bookings', $customer)->assertStatus(403);
    }

    public function test_the_client_list_has_upcoming_and_past(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();
        $a                            = $this->book($customer, $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->json('data.id');
        $b                            = $this->book($customer, $provider, [$service->id], $this->at(self::TOMORROW, '12:00'))->json('data.id');
        $this->api('POST', "/client/bookings/{$b}/cancel", $customer)->assertOk();

        $upcoming = $this->api('GET', '/client/bookings?scope=upcoming', $customer)->assertOk();
        $this->assertSame([$a], array_column($upcoming->json('data.items'), 'id'));
        $past = $this->api('GET', '/client/bookings?scope=past', $customer)->assertOk();
        $this->assertSame([$b], array_column($past->json('data.items'), 'id'));
    }

    public function test_deleting_the_account_is_refused_while_a_booking_is_open_and_clears_notes_after(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client();
        $id                           = $this->book($customer, $provider, [$service->id], $this->at(self::TOMORROW, '10:00'), ['notes' => 'allergic'])->json('data.id');

        $this->assertTrue(AccountEraser::has('bookings'));

        try {
            AccountEraser::run($customer);
            $this->fail('The eraser must refuse.');
        } catch (BookingException $e) {
            $this->assertSame('BOOKING_ACCOUNT_HAS_BOOKINGS', $e->errorCode);
            $this->assertSame(409, $e->httpStatus);
        }

        $this->api('POST', "/client/bookings/{$id}/cancel", $customer)->assertOk();
        AccountEraser::run($customer);
        $this->assertNull(Booking::query()->find($id)->notes);
    }

    public function test_no_provider_route_uses_rbac_auto_and_every_admin_route_does(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'provider.booking')) {
                $this->assertNotContains('rbac.auto', $route->gatherMiddleware(), $route->getName());
            }
        }

        $this->assertTrue(collect(Route::getRoutes())->contains(fn ($r) => str_starts_with((string) $r->getName(), 'admin.bookings.') && in_array('rbac.auto', $r->gatherMiddleware(), true)));
    }
}
