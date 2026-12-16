<?php

declare(strict_types=1);

namespace Modules\Chat\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Chat\Chat;
use Modules\Chat\Events\MessageSent;
use Modules\Chat\Exceptions\ChatException;
use Modules\Chat\Models\Message;
use Modules\Chat\Testing\ChatHelpers;
use Modules\Chat\Testing\ChatTestRecord;
use Tests\TestCase;

/** The two hooks around sending: no effect when none is registered, a refusal that tells nothing, a narrower recipient list. */
final class ChatHooksTest extends TestCase
{
    use ChatHelpers, RefreshDatabase;

    private User $customer;

    private User $member;

    private ChatTestRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootChat();
        Chat::flushHooks();

        $this->customer = $this->client('Customer');
        $this->member   = $this->client('Member');
        $this->record   = ChatTestRecord::make($this->customer->id, [$this->member->id]);
    }

    protected function tearDown(): void
    {
        Chat::flushHooks();
        $this->tearDownChat();
        parent::tearDown();
    }

    private function send(User $as, string $body = 'hello')
    {
        return $this->api('POST', "/client/chat/chat_test_record/{$this->record->id}/messages", $as, ['body' => $body]);
    }

    public function test_with_no_hook_a_message_is_sent_as_before(): void
    {
        $this->send($this->customer)->assertCreated();
        $this->send($this->member)->assertCreated();
        $this->assertSame(2, Message::query()->count());
    }

    public function test_a_guard_can_refuse_a_message_and_nothing_is_stored(): void
    {
        $seen = [];
        Chat::guardSend('test', function (User $sender, array $participants, string $type, int $id) use (&$seen): void {
            $seen = [$sender->id, $participants, $type, $id];

            throw ChatException::refused();
        });

        $this->send($this->customer)->assertForbidden()->assertJsonPath('message', 'This message could not be sent.');

        $this->assertSame(0, Message::query()->count());
        $this->assertEquals([$this->customer->id, [$this->customer->id => 'customer', $this->member->id => 'provider'], 'chat_test_record', $this->record->id], $seen);
    }

    public function test_a_guard_does_not_open_the_thread_to_a_stranger(): void
    {
        Chat::guardSend('test', fn () => null);

        $this->send($this->client('Stranger'))->assertNotFound();
    }

    public function test_the_refusal_is_neutral_in_arabic_too(): void
    {
        Chat::guardSend('test', fn () => throw ChatException::refused());

        $this->withHeader('Accept-Language', 'ar');
        $this->send($this->customer)->assertForbidden()->assertJsonPath('message', 'تعذّر إرسال هذه الرسالة.');
    }

    public function test_registering_a_hook_under_the_same_name_replaces_it(): void
    {
        Chat::guardSend('test', fn () => throw ChatException::refused());
        Chat::guardSend('test', fn () => null);

        $this->send($this->customer)->assertCreated();
    }

    public function test_a_recipient_filter_narrows_who_is_notified_but_not_who_reads(): void
    {
        $got = [];
        Chat::filterRecipients('test', fn (User $sender, array $recipients) => []);
        Event::listen(MessageSent::class, function ($event) use (&$got): void {
            $got = $event->recipients;
        });

        $this->send($this->customer)->assertCreated();

        $this->assertSame([], $got);
        $this->api('GET', "/client/chat/chat_test_record/{$this->record->id}/messages", $this->member)->assertOk();
    }
}
