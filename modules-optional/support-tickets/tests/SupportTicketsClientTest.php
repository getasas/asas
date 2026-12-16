<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Tests;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Media\Models\Media;
use Modules\SupportTickets\Models\Ticket;
use Modules\SupportTickets\Models\TicketCategory;
use Modules\SupportTickets\Models\TicketMessage;
use Modules\SupportTickets\SupportTickets;
use Modules\SupportTickets\Testing\FakeTicketSubject;
use Modules\SupportTickets\Testing\SupportTicketsHelpers;
use Tests\TestCase;

/** The user's side: open, list, read, reply, close; reopening, limits, files and the related record. */
final class SupportTicketsClientTest extends TestCase
{
    use RefreshDatabase, SupportTicketsHelpers;

    private User $user;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->bootTickets();

        $this->user  = $this->client('User');
        $this->other = $this->client('Other');
    }

    protected function tearDown(): void
    {
        SupportTickets::forget('test_record');
        $this->tearDownTickets();
        parent::tearDown();
    }

    public function test_a_user_opens_lists_reads_and_replies(): void
    {
        $this->api('GET', '/client/support-tickets/form', $this->user)->assertOk()->assertJsonPath('data.categories.0.name', 'General')->assertJsonPath('data.max_attachments', 5);

        $id = (int) $this->openTicket($this->user)->assertCreated()
            ->assertJsonPath('data.status', 'open')->assertJsonPath('data.can_reply', true)
            ->assertJsonPath('data.reference', 'TK-'.str_pad((string) Ticket::query()->max('id'), 6, '0', STR_PAD_LEFT))
            ->json('data.id');

        $this->api('GET', '/client/support-tickets', $this->user)->assertOk()->assertJsonCount(1, 'data.items');
        $this->api('GET', '/client/support-tickets?status=closed', $this->user)->assertOk()->assertJsonCount(0, 'data.items');

        $this->api('POST', "/client/support-tickets/{$id}/replies", $this->user, ['message' => 'Still failing'])->assertCreated()->assertJsonPath('data.from', 'me');

        $this->api('GET', "/client/support-tickets/{$id}", $this->user)->assertOk()
            ->assertJsonPath('data.ticket.subject', 'I cannot pay')->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.1.body', 'Still failing')->assertJsonMissingPath('data.notes')->assertJsonMissingPath('data.ticket.priority');
    }

    public function test_somebody_elses_ticket_is_not_found_and_guests_are_refused(): void
    {
        $id = $this->ticketId($this->user);

        foreach ([['GET', ''], ['POST', '/replies'], ['POST', '/close']] as [$method, $tail]) {
            $this->api($method, "/client/support-tickets/{$id}{$tail}", $this->other, ['message' => 'x'])->assertNotFound()->assertJsonPath('data.error_code', 'TICKET_NOT_FOUND');
        }

        $this->api('GET', '/client/support-tickets', $this->other)->assertOk()->assertJsonCount(0, 'data.items');
        $this->api('GET', '/client/support-tickets', null)->assertUnauthorized();
    }

    public function test_a_closed_ticket_reopens_inside_the_window_only(): void
    {
        $id    = $this->ticketId($this->user);
        $reply = fn () => $this->api('POST', "/client/support-tickets/{$id}/replies", $this->user, ['message' => 'again']);

        $this->api('POST', "/client/support-tickets/{$id}/close", $this->user)->assertOk()->assertJsonPath('data.status', 'closed');
        $this->api('POST', "/client/support-tickets/{$id}/close", $this->user)->assertOk()->assertJsonPath('data.status', 'closed');

        $this->later(days: 6);
        $reply()->assertCreated();
        $this->assertSame('open', Ticket::query()->find($id)->status->value);

        $this->api('POST', "/client/support-tickets/{$id}/close", $this->user)->assertOk();
        $this->later(days: 8);
        $reply()->assertStatus(422)->assertJsonPath('data.error_code', 'TICKET_CLOSED');
        $this->api('GET', "/client/support-tickets/{$id}", $this->user)->assertOk()->assertJsonPath('data.ticket.can_reply', false);

        config(['support-tickets.reopen_days' => 'always']);
        $reply()->assertCreated();
    }

    public function test_the_same_request_sent_twice_makes_one_ticket_and_one_reply(): void
    {
        $first = $this->ticketId($this->user, ['client_token' => 'abc']);
        $this->assertSame($first, $this->ticketId($this->user, ['client_token' => 'abc']));
        $this->assertSame(1, Ticket::query()->count());

        $send = fn () => (int) $this->api('POST', "/client/support-tickets/{$first}/replies", $this->user, ['message' => 'hi', 'client_token' => 'r1'])->assertCreated()->json('data.id');
        $this->assertSame($send(), $send());
        $this->assertSame(2, TicketMessage::query()->count());
    }

    public function test_open_tickets_and_sending_are_limited(): void
    {
        config(['support-tickets.open_limit' => 1]);
        $id = $this->ticketId($this->user);
        $this->openTicket($this->user)->assertStatus(422)->assertJsonPath('data.error_code', 'TICKET_OPEN_LIMIT');

        $this->api('POST', "/client/support-tickets/{$id}/close", $this->user)->assertOk();
        $this->openTicket($this->user)->assertCreated();

        config(['support-tickets.open_limit' => 10, 'support-tickets.rate_limit_per_minute' => 1]);
        $this->openTicket($this->other)->assertCreated();
        $this->openTicket($this->other)->assertStatus(429)->assertJsonPath('data.error_code', 'TICKET_RATE_LIMITED');
    }

    public function test_only_an_active_category_and_a_message_with_something_in_it(): void
    {
        $off = TicketCategory::query()->create(['name_en' => 'Old', 'name_ar' => 'قديم', 'is_active' => false]);

        $this->openTicket($this->user, ['category_id' => $off->id])->assertStatus(422);
        $this->openTicket($this->user, ['message' => ''])->assertStatus(422);

        $id = $this->ticketId($this->user);
        $this->api('POST', "/client/support-tickets/{$id}/replies", $this->user, [])->assertStatus(422)->assertJsonPath('data.error_code', 'TICKET_EMPTY_MESSAGE');
    }

    public function test_only_the_senders_own_upload_is_attached(): void
    {
        $mine   = $this->upload($this->user);
        $theirs = $this->upload($this->other);

        $this->openTicket($this->user, ['attachments' => [$theirs->hash]])->assertStatus(422)->assertJsonPath('data.error_code', 'TICKET_BAD_ATTACHMENT');

        $id = $this->ticketId($this->user, ['attachments' => [$mine->hash]]);
        $this->api('GET', "/client/support-tickets/{$id}", $this->user)->assertOk()->assertJsonPath('data.messages.0.attachments.0.hash', $mine->hash);

        // A used upload cannot be attached again.
        $this->api('POST', "/client/support-tickets/{$id}/replies", $this->user, ['attachments' => [$mine->hash]])->assertStatus(422);
    }

    public function test_a_related_record_must_be_the_users_own(): void
    {
        $this->openTicket($this->user, ['record_type' => 'test_record', 'record_id' => $this->user->id])->assertStatus(422)->assertJsonPath('data.error_code', 'TICKET_BAD_RECORD');

        SupportTickets::register('test_record', FakeTicketSubject::class);

        $this->openTicket($this->user, ['record_type' => 'test_record', 'record_id' => $this->other->id])->assertStatus(422)->assertJsonPath('data.error_code', 'TICKET_BAD_RECORD');
        $this->openTicket($this->user, ['record_type' => 'test_record'])->assertStatus(422);
        $this->openTicket($this->user, ['record_type' => 'test_record', 'record_id' => $this->user->id])->assertCreated()
            ->assertJsonPath('data.record.label', "Test record #{$this->user->id}");
    }

    public function test_deleting_the_account_removes_the_users_tickets_and_files(): void
    {
        $file = $this->upload($this->user);
        $this->ticketId($this->user, ['attachments' => [$file->hash]]);
        $this->ticketId($this->other);

        AccountEraser::run($this->user);

        $this->assertSame([$this->other->id], Ticket::query()->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, TicketMessage::query()->count());
        $this->assertNull(Media::query()->where('hash', $file->hash)->first());
    }
}
