<?php

declare(strict_types=1);

namespace Modules\Chat\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Chat\Models\Message;
use Modules\Chat\Testing\ChatHelpers;
use Modules\Chat\Testing\ChatTestRecord;
use Tests\TestCase;

/** The chat rules on a record that needs no other module: who may talk, the poll, read state, windows, closing, files. */
final class ChatTest extends TestCase
{
    use ChatHelpers, RefreshDatabase;

    private User $customer;

    private User $member;

    private User $stranger;

    private ChatTestRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootChat();

        $this->customer = $this->client('Customer');
        $this->member   = $this->client('Member');
        $this->stranger = $this->client('Stranger');
        $this->record   = ChatTestRecord::make($this->customer->id, [$this->member->id]);
    }

    protected function tearDown(): void
    {
        $this->tearDownChat();
        parent::tearDown();
    }

    private function url(string $tail = ''): string
    {
        return "/client/chat/chat_test_record/{$this->record->id}{$tail}";
    }

    private function say(User $who, string $body): int
    {
        return (int) $this->api('POST', $this->url('/messages'), $who, ['body' => $body])->assertCreated()->json('data.id');
    }

    public function test_both_sides_talk_and_see_who_wrote_what(): void
    {
        $this->api('POST', $this->url('/messages'), $this->customer, ['body' => ' Hello '])->assertCreated()
            ->assertJsonPath('data.body', 'Hello')->assertJsonPath('data.mine', true)
            ->assertJsonPath('data.sender.name', 'Customer')->assertJsonPath('data.sender.side', 'customer');
        $this->say($this->member, 'Hi, how can we help?');

        $seen = $this->api('GET', $this->url('/messages'), $this->customer)->assertOk();
        $seen->assertJsonCount(2, 'data.messages')->assertJsonPath('data.messages.0.body', 'Hello')->assertJsonPath('data.messages.1.mine', false)
            ->assertJsonPath('data.messages.1.sender.side', 'provider')->assertJsonPath('data.has_more', false);
        $this->assertNotEmpty($seen->json('data.server_time'));
    }

    public function test_anyone_else_gets_404_everywhere_and_learns_nothing(): void
    {
        $id = $this->say($this->customer, 'private');

        foreach ([['GET', ''], ['GET', '/messages'], ['POST', '/messages'], ['PUT', "/messages/{$id}"], ['DELETE', "/messages/{$id}"], ['POST', '/read']] as [$method, $tail]) {
            $this->api($method, $this->url($tail), $this->stranger, ['body' => 'x'])->assertNotFound()->assertJsonPath('data.error_code', 'CHAT_NOT_FOUND');
        }

        $this->api('GET', '/client/chat/chat_test_record/99999/messages', $this->customer)->assertNotFound();
        $this->api('GET', '/client/chat/nothing/1/messages', $this->customer)->assertNotFound();
        $this->api('GET', $this->url('/messages'), null)->assertUnauthorized();
        $this->assertSame(0, Message::query()->where('sender_id', $this->stranger->id)->count());
    }

    public function test_access_follows_current_membership(): void
    {
        $this->say($this->customer, 'before');

        $this->record->forceFill(['member_ids' => [$this->member->id, $this->stranger->id]])->save(); // joins later: reads the history
        $this->api('GET', $this->url('/messages'), $this->stranger)->assertOk()->assertJsonPath('data.messages.0.body', 'before');

        $this->record->forceFill(['member_ids' => [$this->stranger->id]])->save(); // the first member is removed: gone at once
        $this->api('GET', $this->url('/messages'), $this->member)->assertNotFound();
        $this->api('POST', $this->url('/messages'), $this->member, ['body' => 'still here?'])->assertNotFound();
        $this->api('GET', '/client/chat/threads', $this->member)->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_poll_by_cursor_history_and_change_feed(): void
    {
        $ids = [];
        foreach (range(1, 5) as $i) {
            $ids[] = $this->say($i % 2 ? $this->customer : $this->member, "m{$i}");
        }

        // Latest page, then what is older than the first of it.
        $page = $this->api('GET', $this->url('/messages?limit=2'), $this->customer)->assertOk();
        $this->assertSame(['m4', 'm5'], array_column($page->json('data.messages'), 'body'));
        $page->assertJsonPath('data.has_more', true);

        $older = $this->api('GET', $this->url("/messages?limit=2&before_id={$ids[3]}"), $this->customer)->assertOk();
        $this->assertSame(['m2', 'm3'], array_column($older->json('data.messages'), 'body'));

        // New since a cursor; nothing new is an empty list, not an error.
        $this->api('GET', $this->url("/messages?after_id={$ids[2]}"), $this->customer)->assertOk()->assertJsonCount(2, 'data.messages');
        $this->api('GET', $this->url("/messages?after_id={$ids[4]}"), $this->customer)->assertOk()->assertJsonCount(0, 'data.messages')->assertJsonPath('data.has_more', false);

        // An edit and a delete are invisible to after_id (old ids) but arrive in the change feed.
        Carbon::setTestNow(Carbon::now()->addMinute()); // the feed is inclusive of the second it was asked in
        $since = $this->api('GET', $this->url("/messages?after_id={$ids[4]}"), $this->customer)->json('data.server_time');
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        $this->api('PUT', $this->url("/messages/{$ids[3]}"), $this->member, ['body' => 'm4 fixed'])->assertOk()->assertJsonPath('data.edited', true);
        $this->api('DELETE', $this->url("/messages/{$ids[4]}"), $this->customer)->assertOk()->assertJsonPath('data.deleted', true);

        $this->api('GET', $this->url("/messages?after_id={$ids[4]}"), $this->member)->assertJsonCount(0, 'data.messages');
        $feed = $this->api('GET', $this->url('/messages?updated_since='.urlencode($since)), $this->member)->assertOk();
        $this->assertSame([$ids[3], $ids[4]], array_column($feed->json('data.messages'), 'id'));
        $this->assertSame('m4 fixed', $feed->json('data.messages.0.body'));
        $this->assertNull($feed->json('data.messages.1.body'));
    }

    public function test_unread_counts_follow_a_pointer_that_never_moves_back(): void
    {
        $a = $this->say($this->member, 'one');
        $b = $this->say($this->member, 'two');
        $this->say($this->customer, 'my own message');

        $this->api('GET', $this->url(), $this->customer)->assertOk()->assertJsonPath('data.unread', 2)->assertJsonPath('data.my_side', 'customer');
        $this->api('GET', '/client/chat/unread', $this->customer)->assertOk()->assertJsonPath('data.unread', 2);
        $this->api('GET', '/client/chat/threads', $this->customer)->assertOk()->assertJsonPath('data.items.0.unread', 2)->assertJsonPath('data.items.0.record.id', $this->record->id);
        $this->api('GET', '/client/chat/unread', $this->member)->assertJsonPath('data.unread', 1); // the customer's message

        $this->api('POST', $this->url('/read'), $this->customer, ['message_id' => $a])->assertOk()->assertJsonPath('data.unread', 1);
        $this->api('POST', $this->url('/read'), $this->customer, ['message_id' => 1])->assertJsonPath('data.unread', 1); // an older id never moves it back
        $this->api('POST', $this->url('/read'), $this->customer)->assertJsonPath('data.unread', 0);
        $this->api('GET', '/client/chat/unread', $this->customer)->assertJsonPath('data.unread', 0);

        $this->api('DELETE', $this->url("/messages/{$b}"), $this->member)->assertOk();
        $c = $this->say($this->member, 'three');
        $this->api('DELETE', $this->url("/messages/{$c}"), $this->member)->assertOk();
        $this->api('GET', $this->url(), $this->customer)->assertJsonPath('data.unread', 0); // deleted messages are not unread
    }

    public function test_edit_and_delete_are_own_and_inside_the_window(): void
    {
        $mine  = $this->say($this->customer, 'typo');
        $other = $this->say($this->member, 'not yours');

        $this->api('PUT', $this->url("/messages/{$other}"), $this->customer, ['body' => 'x'])->assertForbidden()->assertJsonPath('data.error_code', 'CHAT_NOT_YOUR_MESSAGE');
        $this->api('DELETE', $this->url("/messages/{$other}"), $this->customer)->assertForbidden();
        $this->api('PUT', $this->url("/messages/{$mine}"), $this->customer, ['body' => ''])->assertStatus(422);

        Carbon::setTestNow(Carbon::now()->addMinutes(16));
        $this->api('PUT', $this->url("/messages/{$mine}"), $this->customer, ['body' => 'late'])->assertForbidden()->assertJsonPath('data.error_code', 'CHAT_EDIT_WINDOW_CLOSED');
        $this->api('DELETE', $this->url("/messages/{$mine}"), $this->customer)->assertForbidden();

        Carbon::setTestNow(Carbon::now()->subMinutes(10));
        $this->api('DELETE', $this->url("/messages/{$mine}"), $this->customer)->assertOk()->assertJsonPath('data.body', null)->assertJsonPath('data.attachments', []);
        $this->api('PUT', $this->url("/messages/{$mine}"), $this->customer, ['body' => 'back'])->assertForbidden(); // a deleted message stays deleted

        $this->assertSame('typo', Message::query()->findOrFail($mine)->body); // the row and its text stay in the database

        config(['chat.edit_window_minutes' => 0]);
        $fresh = $this->say($this->customer, 'no window');
        $this->api('DELETE', $this->url("/messages/{$fresh}"), $this->customer)->assertForbidden();
    }

    public function test_the_thread_closes_after_the_window_and_reopens_with_the_record(): void
    {
        $id = $this->say($this->customer, 'last words');

        $this->record->forceFill(['closed_at' => now()])->save();
        $this->api('GET', $this->url(), $this->customer)->assertJsonPath('data.closed', false)->assertJsonPath('data.closes_at', now()->addHours(72)->utc()->toIso8601String());
        $this->say($this->member, 'still open for 72 hours');

        Carbon::setTestNow(now()->addHours(72)->addMinute());
        $this->api('GET', $this->url(), $this->customer)->assertJsonPath('data.closed', true);
        $this->api('POST', $this->url('/messages'), $this->customer, ['body' => 'too late'])->assertForbidden()->assertJsonPath('data.error_code', 'CHAT_THREAD_CLOSED');
        $this->api('PUT', $this->url("/messages/{$id}"), $this->customer, ['body' => 'x'])->assertForbidden();
        $this->api('GET', $this->url('/messages'), $this->customer)->assertOk()->assertJsonCount(2, 'data.messages'); // still readable
        $this->api('POST', $this->url('/read'), $this->customer)->assertOk();

        $this->record->forceFill(['closed_at' => null])->save(); // the record reopened
        $this->api('POST', $this->url('/messages'), $this->customer, ['body' => 'back'])->assertCreated();

        config(['chat.close_after_hours' => 0]); // 0 = never closes
        $this->record->forceFill(['closed_at' => now()->subYear()])->save();
        $this->api('POST', $this->url('/messages'), $this->customer, ['body' => 'a year later'])->assertCreated();
    }

    public function test_attachments_are_the_senders_own_unattached_uploads(): void
    {
        $mine  = $this->upload($this->customer);
        $theirs = $this->upload($this->member, 'theirs.pdf');

        $this->api('POST', $this->url('/messages'), $this->customer, ['attachments' => [$theirs->hash]])->assertStatus(422)->assertJsonPath('data.error_code', 'CHAT_BAD_ATTACHMENT');
        $this->api('POST', $this->url('/messages'), $this->customer, ['attachments' => ['no-such-hash']])->assertStatus(422);

        $sent = $this->api('POST', $this->url('/messages'), $this->customer, ['body' => 'the invoice', 'attachments' => [$mine->hash]])->assertCreated();
        $sent->assertJsonCount(1, 'data.attachments')->assertJsonPath('data.attachments.0.hash', $mine->hash)->assertJsonPath('data.attachments.0.mime_type', 'application/pdf');

        // The same file cannot be sent twice, and the other side sees it.
        $this->api('POST', $this->url('/messages'), $this->customer, ['attachments' => [$mine->hash]])->assertStatus(422);
        $this->api('GET', $this->url('/messages'), $this->member)->assertJsonPath('data.messages.0.attachments.0.name', 'invoice.pdf');

        // Only a file alone is a message; nothing at all is not.
        $this->api('POST', $this->url('/messages'), $this->customer, ['attachments' => [$this->upload($this->customer, 'two.pdf')->hash]])->assertCreated()->assertJsonPath('data.body', null);
        $this->api('POST', $this->url('/messages'), $this->customer, [])->assertStatus(422)->assertJsonPath('data.error_code', 'CHAT_EMPTY_MESSAGE');
        $this->api('POST', $this->url('/messages'), $this->customer, ['body' => '   '])->assertStatus(422);

        config(['chat.attachments' => 'off']);
        $this->api('POST', $this->url('/messages'), $this->customer, ['attachments' => [$this->upload($this->customer, 'three.pdf')->hash]])->assertStatus(422)->assertJsonPath('data.error_code', 'CHAT_ATTACHMENTS_OFF');

        config(['chat.attachments' => 'on']);
        $this->api('POST', $this->url('/messages'), $this->customer, ['body' => str_repeat('a', 2001)])->assertStatus(422);
        $this->api('POST', $this->url('/messages'), $this->customer, ['attachments' => array_map(fn ($i) => "h{$i}", range(1, 6))])->assertStatus(422);
    }

    public function test_a_person_sending_too_fast_gets_429(): void
    {
        config(['chat.rate_limit_per_minute' => 3]);

        foreach (range(1, 3) as $i) {
            $this->say($this->customer, "m{$i}");
        }

        $this->api('POST', $this->url('/messages'), $this->customer, ['body' => 'one too many'])->assertStatus(429)->assertJsonPath('data.error_code', 'CHAT_RATE_LIMITED');
        $this->say($this->member, 'another person is not limited');

        Carbon::setTestNow(now()->addMinute()->addSecond());
        $this->say($this->customer, 'a minute later');
    }

    public function test_the_notification_is_private_by_default_once_until_read(): void
    {
        $this->requiresNotifications();

        $this->say($this->customer, 'my secret price is 900');
        $this->say($this->customer, 'second message');

        $inbox = $this->member->notifications()->get();
        $this->assertCount(1, $inbox, 'one notification per thread until the person reads');
        $this->assertStringNotContainsString('secret', json_encode($inbox->first()->data));
        $this->assertStringContainsString('Test record #'.$this->record->id, json_encode($inbox->first()->data));
        $this->assertCount(0, $this->customer->notifications()->get(), 'the sender is not notified');

        $this->api('POST', $this->url('/read'), $this->member)->assertOk(); // reading re-arms it
        $this->say($this->customer, 'third');
        $this->assertCount(2, $this->member->notifications()->get());

        Carbon::setTestNow(now()->addMinutes(31)); // or the interval passes
        $this->say($this->customer, 'fourth');
        $this->assertCount(3, $this->member->notifications()->get());
    }

    public function test_preview_shows_the_start_of_the_text_and_off_sends_nothing(): void
    {
        $this->requiresNotifications();

        config(['chat.notify' => 'preview']);
        $this->say($this->customer, str_repeat('x', 200));
        $text = json_encode($this->member->notifications()->first()->data);
        $this->assertStringContainsString(str_repeat('x', 80), $text);
        $this->assertStringNotContainsString(str_repeat('x', 81), $text);

        config(['chat.notify' => 'off']);
        $this->say($this->member, 'quiet');
        $this->assertCount(0, $this->customer->notifications()->get());
    }

    public function test_the_admin_reads_any_thread_and_hides_a_message_with_a_reason(): void
    {
        $this->requiresAdmin();

        $id = $this->say($this->customer, 'rude words');
        $this->say($this->member, 'fine');
        $thread = Message::query()->findOrFail($id)->thread_id;

        $this->api('GET', '/admin/chat/threads', $this->customer)->assertForbidden();

        $admin = $this->superAdmin();
        $this->api('GET', '/admin/chat/threads?record_type=chat_test_record', $admin)->assertOk()->assertJsonPath('data.items.0.id', $thread)->assertJsonPath('data.meta.total', 1);
        $this->api('GET', "/admin/chat/threads/{$thread}/messages", $admin)->assertOk()->assertJsonCount(2, 'data.messages')->assertJsonPath('data.messages.0.body', 'rude words');

        $this->api('POST', "/admin/chat/messages/{$id}/hide", $admin, [])->assertStatus(422);
        $this->api('POST', "/admin/chat/messages/{$id}/hide", $admin, ['reason' => 'abuse'])->assertOk()->assertJsonPath('data.hidden', true)->assertJsonPath('data.hidden_reason', 'abuse');

        // Participants see a hidden message as hidden: no text, and it cannot be edited back.
        $row = $this->api('GET', $this->url('/messages'), $this->member)->json('data.messages.0');
        $this->assertTrue($row['hidden']);
        $this->assertNull($row['body']);
        $this->api('PUT', $this->url("/messages/{$id}"), $this->customer, ['body' => 'again'])->assertForbidden();
        $this->api('GET', "/admin/chat/threads/{$thread}/messages", $admin)->assertJsonPath('data.messages.0.body', 'rude words'); // staff still see it

        $this->api('POST', "/admin/chat/messages/{$id}/unhide", $admin)->assertOk()->assertJsonPath('data.hidden', false);
        $this->api('GET', $this->url('/messages'), $this->member)->assertJsonPath('data.messages.0.body', 'rude words');
    }

    public function test_the_admin_routes_need_their_permission(): void
    {
        $this->requiresAdmin();

        $id    = $this->say($this->customer, 'hello');
        $staff = $this->staff(['admin.chat.threads.index']);

        $this->api('GET', '/admin/chat/threads', $staff)->assertOk();
        $this->api('POST', "/admin/chat/messages/{$id}/hide", $staff, ['reason' => 'x'])->assertForbidden();
    }

    private function requiresNotifications(): void
    {
        if (! class_exists(\App\Notifications\GeneralNotification::class)) {
            $this->markTestSkipped('The notifications module is not installed.');
        }
    }
}
