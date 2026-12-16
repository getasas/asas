<?php

declare(strict_types=1);

namespace Modules\Reports\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Chat\Chat;
use Modules\Chat\Events\MessageSent;
use Modules\Chat\Exceptions\ChatException;
use Modules\Chat\Models\Message;
use Modules\Chat\Models\Thread;
use Modules\Chat\Testing\ChatHelpers;
use Modules\Chat\Testing\ChatTestRecord;
use Modules\Reports\Links\ChatBlockHooks;
use Modules\Reports\Links\ChatMessageReportTarget;
use Modules\Reports\Models\Report;
use Tests\TestCase;

/** The reports + chat link: reporting a message, hiding it through chat, and what a block does to sending. Needs chat. */
final class ReportsChatLinkTest extends TestCase
{
    use ChatHelpers, RefreshDatabase;

    private User $customer;

    private User $memberA;

    private User $memberB;

    private ChatTestRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootChat();
        Chat::flushHooks();
        ChatMessageReportTarget::register();
        ChatBlockHooks::register();
        config(['reports.auto_hide_after' => 'off', 'reports.limit_per_day' => 20]);

        $this->customer = $this->client('Customer');
        $this->memberA  = $this->client('Member A');
        $this->memberB  = $this->client('Member B');
        $this->record   = ChatTestRecord::make($this->customer->id, [$this->memberA->id]);
    }

    protected function tearDown(): void
    {
        Chat::flushHooks();
        $this->tearDownChat();
        parent::tearDown();
    }

    private function url(string $tail = 'messages'): string
    {
        return "/client/chat/chat_test_record/{$this->record->id}/{$tail}";
    }

    private function block(User $by, User $who): void
    {
        $this->api('PUT', "/client/blocks/{$who->id}", $by)->assertOk();
    }

    public function test_a_person_in_the_conversation_reports_a_message_and_a_stranger_cannot(): void
    {
        $id = $this->api('POST', $this->url(), $this->memberA, ['body' => 'rude words'])->assertCreated()->json('data.id');

        $this->api('POST', '/client/reports', $this->customer, ['type' => 'chat_message', 'id' => $id, 'reason' => 'abusive'])->assertCreated();
        $report = Report::query()->sole();
        $this->assertSame($this->memberA->id, $report->reported_user_id);
        $this->assertSame('rude words', $report->snapshot['text']);

        $this->api('POST', '/client/reports', $this->client('Stranger'), ['type' => 'chat_message', 'id' => $id, 'reason' => 'abusive'])->assertNotFound();
        $this->api('POST', '/client/reports', $this->memberA, ['type' => 'chat_message', 'id' => $id, 'reason' => 'abusive'])->assertStatus(422);
    }

    public function test_an_admin_hides_a_reported_message_through_chat(): void
    {
        $this->requiresAdmin();
        $id    = $this->api('POST', $this->url(), $this->memberA, ['body' => 'rude words'])->assertCreated()->json('data.id');
        $rid   = $this->api('POST', '/client/reports', $this->customer, ['type' => 'chat_message', 'id' => $id, 'reason' => 'abusive'])->json('data.id');
        $admin = $this->staff(['admin.reports.decide', 'admin.reports.show']);

        $this->api('POST', "/admin/reports/{$rid}/decision", $admin, ['decision' => 'actioned', 'note' => 'abuse'])->assertOk();

        $message = Message::query()->findOrFail($id);
        $this->assertTrue($message->isHidden());
        $this->assertSame($admin->id, (int) $message->hidden_by);
        $this->api('GET', "/admin/reports/{$rid}", $admin)->assertOk()->assertJsonPath('data.current.text', 'rude words');
    }

    public function test_a_block_stops_new_messages_both_ways_and_the_refusal_tells_nothing(): void
    {
        $this->api('POST', $this->url(), $this->customer, ['body' => 'before'])->assertCreated();
        $this->block($this->customer, $this->memberA);

        // Both directions, the old message stays readable.
        $this->api('POST', $this->url(), $this->customer, ['body' => 'after'])->assertForbidden()->assertJsonPath('message', 'This message could not be sent.');
        $this->api('POST', $this->url(), $this->memberA, ['body' => 'after'])->assertForbidden()->assertJsonPath('message', 'This message could not be sent.');
        $this->assertSame(1, Message::query()->count());
        $this->api('GET', $this->url(), $this->memberA)->assertOk()->assertJsonCount(1, 'data.messages');

        // Unblocking opens it again.
        $this->api('DELETE', "/client/blocks/{$this->customer->id}", $this->memberA)->assertOk();
        $this->api('DELETE', "/client/blocks/{$this->memberA->id}", $this->customer)->assertOk();
        $this->api('POST', $this->url(), $this->customer, ['body' => 'again'])->assertCreated();
    }

    public function test_a_block_stops_the_first_message_of_a_thread_too(): void
    {
        $this->block($this->memberA, $this->customer);

        $this->api('POST', $this->url(), $this->customer, ['body' => 'hello'])->assertForbidden();
        $this->assertSame(0, Thread::query()->count());
    }

    public function test_the_refusal_is_the_same_in_arabic(): void
    {
        $this->block($this->customer, $this->memberA);

        $this->withHeader('Accept-Language', 'ar');
        $this->api('POST', $this->url(), $this->memberA, ['body' => 'x'])->assertForbidden()->assertJsonPath('message', 'تعذّر إرسال هذه الرسالة.');
    }

    public function test_in_a_group_a_message_is_sent_unless_the_whole_other_side_is_blocked_and_the_blocked_are_not_notified(): void
    {
        $record = ChatTestRecord::make($this->customer->id, [$this->memberA->id, $this->memberB->id]);
        $url    = "/client/chat/chat_test_record/{$record->id}/messages";
        $heard  = [];
        Event::listen(MessageSent::class, function ($e) use (&$heard): void {
            $heard = $e->recipients;
        });

        $this->block($this->customer, $this->memberA);
        $this->api('POST', $url, $this->customer, ['body' => 'to B'])->assertCreated();
        $this->assertSame([$this->memberB->id], $heard);

        $this->block($this->customer, $this->memberB);
        $this->api('POST', $url, $this->customer, ['body' => 'to nobody'])->assertForbidden();
    }

    public function test_a_blocked_team_member_cannot_write_to_the_person_who_blocked_them(): void
    {
        $record = ChatTestRecord::make($this->customer->id, [$this->memberA->id, $this->memberB->id]);
        $url    = "/client/chat/chat_test_record/{$record->id}/messages";
        $heard  = [];
        Event::listen(MessageSent::class, function ($e) use (&$heard): void {
            $heard = $e->recipients;
        });

        // The customer blocks one member (B). A, the other member, is not blocked.
        $this->block($this->customer, $this->memberB);

        $this->api('POST', $url, $this->memberB, ['body' => 'hello'])->assertForbidden()->assertJsonPath('message', 'This message could not be sent.');
        $this->assertSame(0, Message::query()->count());

        // The customer can still write to the provider side; B is not notified. A can write to the customer.
        $this->api('POST', $url, $this->customer, ['body' => 'to the team'])->assertCreated();
        $this->assertSame([$this->memberA->id], $heard);
        $this->api('POST', $url, $this->memberA, ['body' => 'reply'])->assertCreated();
        $this->assertEqualsCanonicalizing([$this->customer->id, $this->memberB->id], $heard); // B only hears what is written by someone B has no block with
    }

    public function test_when_everyone_is_on_one_side_the_others_are_everyone_else(): void
    {
        $oneSide = [$this->customer->id => 'customer', $this->memberA->id => 'customer', $this->memberB->id => 'customer'];

        $this->block($this->customer, $this->memberA);
        Chat::assertCanSend($this->customer, $oneSide, 'chat_test_record', $this->record->id);

        $this->block($this->customer, $this->memberB);
        $this->expectException(ChatException::class);
        Chat::assertCanSend($this->customer, $oneSide, 'chat_test_record', $this->record->id);
    }

    public function test_without_a_block_nothing_changes(): void
    {
        $this->api('POST', $this->url(), $this->customer, ['body' => 'hi'])->assertCreated();
        $this->api('POST', $this->url(), $this->memberA, ['body' => 'hi back'])->assertCreated();
    }
}
