<?php

declare(strict_types=1);

namespace Modules\Chat\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Chat\Models\Message;
use Tests\TestCase;

/** The chat + bookings link: who may talk on a booking, when it closes, and my conversations as a customer and as a provider member. */
final class BookingChatLinkTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase;

    private const TOMORROW = '2026-12-15';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootBookings();
        config(['chat.notify' => 'private', 'chat.edit_window_minutes' => 15, 'chat.close_after_hours' => 72, 'chat.attachments' => 'on', 'chat.rate_limit_per_minute' => 30]);
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    /** @return array{0: Booking, 1: \App\Models\User, 2: \App\Models\User, 3: \App\Models\User} booking, customer, owner, manager */
    private function booking(): array
    {
        $manager                = $this->client(['full_name' => 'Manager']);
        [$provider, $owner, $s] = $this->bookableProvider(['manager' => $manager]);
        $customer               = $this->client(['full_name' => 'Customer']);
        $id                     = $this->book($customer, $provider, [$s->id], $this->at(self::TOMORROW, '10:00'))->assertCreated()->json('data.id');

        return [Booking::query()->findOrFail($id), $customer, $owner, $manager];
    }

    public function test_the_customer_and_every_provider_member_talk_nobody_else(): void
    {
        [$booking, $customer, $owner, $manager] = $this->booking();
        $url                                    = "/client/chat/booking/{$booking->id}/messages";

        $this->api('POST', $url, $customer, ['body' => 'Can you come 15 minutes later?'])->assertCreated()->assertJsonPath('data.sender.side', 'customer');
        $this->api('POST', $url, $manager, ['body' => 'Yes, no problem'])->assertCreated()->assertJsonPath('data.sender.side', 'provider')->assertJsonPath('data.sender.name', 'Manager');
        $this->api('GET', $url, $owner)->assertOk()->assertJsonCount(2, 'data.messages');

        $other = $this->client(['full_name' => 'Other customer']);
        $this->api('GET', $url, $other)->assertNotFound();
        $this->api('POST', $url, $other, ['body' => 'hi'])->assertNotFound();

        // A member of another provider is a stranger here.
        [, $otherOwner] = $this->bookableProvider();
        $this->api('GET', $url, $otherOwner)->assertNotFound();

        $this->api('GET', "/client/chat/booking/{$booking->id}", $customer)->assertOk()->assertJsonPath('data.label', "Booking #{$booking->id}")->assertJsonPath('data.my_side', 'customer');
    }

    public function test_my_conversations_list_the_bookings_I_take_part_in(): void
    {
        [$booking, $customer, $owner] = $this->booking();
        $this->api('POST', "/client/chat/booking/{$booking->id}/messages", $customer, ['body' => 'hello'])->assertCreated();

        $this->api('GET', '/client/chat/threads', $customer)->assertOk()->assertJsonPath('data.items.0.record.type', 'booking')->assertJsonPath('data.items.0.record.id', $booking->id);
        $this->api('GET', '/client/chat/threads', $owner)->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.unread', 1);
        $this->api('GET', '/client/chat/threads?record_type=booking', $owner)->assertJsonCount(1, 'data.items');
        $this->api('GET', '/client/chat/threads', $this->client(['full_name' => 'Nobody']))->assertJsonCount(0, 'data.items');
        $this->api('GET', '/client/chat/unread', $owner)->assertJsonPath('data.unread', 1);
    }

    public function test_the_thread_closes_72_hours_after_the_booking_ends(): void
    {
        [$booking, $customer, $owner] = $this->booking();
        $url                          = "/client/chat/booking/{$booking->id}/messages";

        $this->api('POST', "/client/bookings/{$booking->id}/cancel", $customer, [])->assertOk();
        $this->api('POST', $url, $owner, ['body' => 'sorry to see you cancel'])->assertCreated();

        Carbon::setTestNow(Carbon::now()->addHours(73));
        $this->api('POST', $url, $customer, ['body' => 'too late'])->assertForbidden()->assertJsonPath('data.error_code', 'CHAT_THREAD_CLOSED');
        $this->api('GET', $url, $customer)->assertOk()->assertJsonCount(1, 'data.messages');
    }

    public function test_a_booking_that_awaits_payment_has_no_chat_yet(): void
    {
        [$booking, $customer] = $this->booking();
        $booking->forceFill(['status' => 'awaiting_payment'])->save();

        $this->api('POST', "/client/chat/booking/{$booking->id}/messages", $customer, ['body' => 'early'])->assertNotFound();
        $this->api('GET', '/client/chat/threads', $customer)->assertJsonCount(0, 'data.items');
        $this->assertSame(0, Message::query()->count());
    }

    public function test_a_removed_provider_member_loses_the_conversation(): void
    {
        [$booking, $customer, , $manager] = $this->booking();
        $url                              = "/client/chat/booking/{$booking->id}/messages";
        $this->api('POST', $url, $customer, ['body' => 'hello'])->assertCreated();

        $this->api('GET', $url, $manager)->assertOk();
        \Modules\Providers\Models\ProviderMember::query()->where('user_id', $manager->id)->delete();
        $this->api('GET', $url, $manager)->assertNotFound();
        $this->api('GET', '/client/chat/threads', $manager)->assertJsonCount(0, 'data.items');
    }
}
