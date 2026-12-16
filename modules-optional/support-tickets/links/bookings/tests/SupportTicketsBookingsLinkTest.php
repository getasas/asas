<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\SupportTickets\Models\TicketCategory;
use Tests\TestCase;

/** The support-tickets + bookings link: a ticket may point to the sender's own booking, or one of their provider. */
final class SupportTicketsBookingsLinkTest extends TestCase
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

    public function test_the_customer_and_the_provider_attach_the_booking_nobody_else(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                     = $this->client(['full_name' => 'Customer']);
        $id                           = $this->book($customer, $provider, [$service->id], $this->at(self::TOMORROW, '10:00'))->assertCreated()->json('data.id');
        $category                     = TicketCategory::query()->firstOrCreate(['name_en' => 'General'], ['name_ar' => 'عام']);
        $data                         = ['subject' => 'My booking', 'category_id' => $category->id, 'message' => 'A question', 'record_type' => 'booking', 'record_id' => $id];

        $this->api('POST', '/client/support-tickets', $customer, $data)->assertCreated()->assertJsonPath('data.record.label', "Booking #{$id}");
        $this->api('POST', '/client/support-tickets', $owner, $data)->assertCreated();
        $this->api('POST', '/client/support-tickets', $this->client(['full_name' => 'Other']), $data)->assertStatus(422)->assertJsonPath('data.error_code', 'TICKET_BAD_RECORD');
    }
}
