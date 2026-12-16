<?php

declare(strict_types=1);

namespace Modules\Bookings\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Bookings\Testing\BookingsHelpers;
use Tests\TestCase;

/** Bookings answers in Arabic with Accept-Language: ar: its lines come from the module's lang/ar.json; stored and returned status values stay English. */
final class BookingArabicTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase;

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

    public function test_the_provider_gets_arabic_messages_and_status_words(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $id                           = $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->json('data.id');
        $p                            = "/provider/{$provider->id}/bookings/{$id}";

        $this->withHeader('Accept-Language', 'ar');

        $this->api('POST', "{$p}/start", $owner)->assertStatus(409)
            ->assertJsonPath('message', 'لا يمكن تغيير حالة الحجز من «بانتظار القبول» إلى «قيد التنفيذ».')
            ->assertJsonPath('data.error_code', 'BOOKING_ILLEGAL_TRANSITION');

        $this->api('POST', "{$p}/accept", $owner)->assertOk()
            ->assertJsonPath('message', 'تم قبول الحجز بنجاح.')
            ->assertJsonPath('data.status', 'accepted');
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');

        # Only provider_id is missing, so the message is that one error (no "and more errors" tail).
        $this->api('POST', '/client/bookings', $this->client(), ['service_ids' => [1], 'starts_at' => $this->at('2026-12-15', '10:00')])->assertStatus(422)
            ->assertJsonPath('message', 'حقل مقدم الخدمة مطلوب.');
    }
}
