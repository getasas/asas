<?php

declare(strict_types=1);

namespace Modules\Reviews\Tests;

use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Bookings\Events\BookingCompleted;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Reviews\Models\ReviewAggregate;
use Tests\TestCase;

/** The bookings link: a completed booking is reviewed by its customer once, and the provider's average moves. */
final class ReviewsBookingsLinkTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootBookings();
        config(['reviews.criteria' => 'single', 'reviews.moderation' => 'publish', 'reviews.window_days' => '30', 'reviews.edit_hours' => '48']);
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    /** A booking made through the API and then finished (the state machine is bookings' own test). */
    private function bookingOf($customer, $provider, $service, string $status = 'completed'): Booking
    {
        $id      = $this->book($customer, $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->json('data.id');
        $booking = Booking::query()->findOrFail($id);
        $booking->forceFill(['status' => $status, 'completed_at' => $status === 'completed' ? now() : null])->save();

        return $booking;
    }

    public function test_the_customer_reviews_a_completed_booking_and_the_provider_average_moves(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        $booking                = $this->bookingOf($customer, $provider, $service);

        $this->api('POST', '/client/reviews', $customer, ['source_type' => 'booking', 'source_id' => $booking->id, 'stars' => 4, 'comment' => 'Great'])
            ->assertCreated()->assertJsonPath('data.reviewable.type', 'provider')->assertJsonPath('data.reviewable.id', $provider->id)->assertJsonPath('data.source.type', 'booking');

        $stored = ReviewAggregate::query()->where(['reviewable_type' => 'provider', 'reviewable_id' => $provider->id, 'criterion_id' => 0])->value('average');
        $this->assertSame('4.00', number_format((float) $stored, 2, '.', '')); // sqlite hands decimals back as numbers
        $this->api('POST', '/client/reviews', $customer, ['source_type' => 'booking', 'source_id' => $booking->id, 'stars' => 5])->assertStatus(409);
        $this->api('GET', "/client/reviews?reviewable_type=provider&reviewable_id={$provider->id}", null)->assertOk()->assertJsonPath('data.summary.average', '4.00');
    }

    public function test_only_the_booking_customer_and_only_a_completed_booking(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        $done                   = $this->bookingOf($customer, $provider, $service);
        $open                   = $this->bookingOf($customer, $provider, $service, 'requested');

        $this->api('POST', '/client/reviews', $this->client(), ['source_type' => 'booking', 'source_id' => $done->id, 'stars' => 5])->assertStatus(403)->assertJsonPath('data.error_code', 'REVIEW_NOT_YOUR_SOURCE');
        $this->api('POST', '/client/reviews', $customer, ['source_type' => 'booking', 'source_id' => $open->id, 'stars' => 5])->assertStatus(422)->assertJsonPath('data.error_code', 'REVIEW_SOURCE_NOT_COMPLETED');
        $this->api('POST', '/client/reviews', $customer, ['source_type' => 'booking', 'source_id' => 99999, 'stars' => 5])->assertStatus(404);
    }

    public function test_the_window_counts_from_the_completion_of_the_booking(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        $booking                = $this->bookingOf($customer, $provider, $service);
        $booking->forceFill(['completed_at' => now()->subDays(40)])->save();

        $this->api('POST', '/client/reviews', $customer, ['source_type' => 'booking', 'source_id' => $booking->id, 'stars' => 5])->assertStatus(422)->assertJsonPath('data.error_code', 'REVIEW_WINDOW_CLOSED');
    }

    public function test_completing_a_booking_asks_the_customer_for_a_review_when_notifications_exist(): void
    {
        if (! class_exists(GeneralNotification::class)) {
            $this->markTestSkipped('notifications module not installed');
        }

        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        $booking                = $this->bookingOf($customer, $provider, $service);

        event(new BookingCompleted($booking));

        $note = $customer->notifications()->where('data->payload->scenario', 'review_request')->first();
        $this->assertNotNull($note, 'the customer was not asked for a review');
        $this->assertSame($booking->id, $note->data['payload']['meta']['source_id'] ?? null);
    }
}
