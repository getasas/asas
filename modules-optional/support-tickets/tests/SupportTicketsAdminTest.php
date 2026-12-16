<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Tests;

use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\SupportTickets\Models\Ticket;
use Modules\SupportTickets\Testing\SupportTicketsHelpers;
use Tests\TestCase;

/** The staff side: the inbox, replies, notes, assigning, categories, permissions, auto-close and who is told. */
final class SupportTicketsAdminTest extends TestCase
{
    use RefreshDatabase, SupportTicketsHelpers;

    private const ALL = [
        'admin.support-tickets.index', 'admin.support-tickets.assignees', 'admin.support-tickets.show', 'admin.support-tickets.update',
        'admin.support-tickets.reply', 'admin.support-tickets.note', 'admin.support-tickets.assign', 'admin.support-tickets.close', 'admin.support-tickets.reopen',
        'admin.support-ticket-categories.index', 'admin.support-ticket-categories.store', 'admin.support-ticket-categories.update', 'admin.support-ticket-categories.destroy',
    ];

    private User $user;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->bootTickets();

        $this->user  = $this->client('User');
        $this->agent = $this->staff(self::ALL, 'Agent');
    }

    protected function tearDown(): void
    {
        $this->tearDownTickets();
        parent::tearDown();
    }

    public function test_staff_filter_reply_and_the_user_sees_support(): void
    {
        $id        = $this->ticketId($this->user);
        $reference = Ticket::query()->find($id)->reference();

        $this->api('GET', '/admin/support-tickets?status=open&assignee=none', $this->agent)->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.counts.open', 1);
        $this->api('GET', "/admin/support-tickets?search={$reference}", $this->agent)->assertOk()->assertJsonCount(1, 'data.items');
        $this->api('GET', '/admin/support-tickets?search=nothing', $this->agent)->assertOk()->assertJsonCount(0, 'data.items');

        $this->api('POST', "/admin/support-tickets/{$id}/replies", $this->agent, ['message' => 'Try again now'])->assertCreated()->assertJsonPath('data.author.name', 'Agent');
        $this->api('GET', "/client/support-tickets/{$id}", $this->user)->assertOk()
            ->assertJsonPath('data.ticket.status', 'answered')->assertJsonPath('data.messages.1.from', 'support')->assertJsonPath('data.messages.1.author', 'Support');

        $this->api('POST', "/client/support-tickets/{$id}/replies", $this->user, ['message' => 'No'])->assertCreated();
        $this->assertSame('open', Ticket::query()->find($id)->status->value);
    }

    public function test_a_note_never_reaches_the_user(): void
    {
        $id = $this->ticketId($this->user);

        $this->api('POST', "/admin/support-tickets/{$id}/notes", $this->agent, ['body' => 'secret remark'])->assertCreated();
        $this->api('GET', "/admin/support-tickets/{$id}", $this->agent)->assertOk()->assertJsonPath('data.notes.0.body', 'secret remark');

        $seen = $this->api('GET', "/client/support-tickets/{$id}", $this->user)->assertOk();
        $this->assertStringNotContainsString('secret remark', $seen->getContent());
        $this->assertSame('open', Ticket::query()->find($id)->status->value);
    }

    public function test_priority_assigning_closing_and_reopening(): void
    {
        $id = $this->ticketId($this->user);

        $this->api('PUT', "/admin/support-tickets/{$id}", $this->agent, ['priority' => 'high'])->assertOk()->assertJsonPath('data.priority', 'high');
        $this->api('POST', "/admin/support-tickets/{$id}/assign", $this->agent, ['assignee_id' => $this->user->id])->assertStatus(422)->assertJsonPath('data.error_code', 'TICKET_BAD_ASSIGNEE');
        $this->api('POST', "/admin/support-tickets/{$id}/assign", $this->agent, ['assignee_id' => $this->agent->id])->assertOk()->assertJsonPath('data.assignee.name', 'Agent');
        $this->api('GET', '/admin/support-tickets?assignee=me', $this->agent)->assertOk()->assertJsonCount(1, 'data.items');
        $this->api('POST', "/admin/support-tickets/{$id}/assign", $this->agent, ['assignee_id' => null])->assertOk()->assertJsonPath('data.assignee', null);

        $this->api('POST', "/admin/support-tickets/{$id}/close", $this->agent)->assertOk()->assertJsonPath('data.closed_by', 'staff');
        $this->api('POST', "/admin/support-tickets/{$id}/reopen", $this->agent)->assertOk()->assertJsonPath('data.status', 'open');
    }

    public function test_staff_do_not_handle_their_own_ticket(): void
    {
        $id = $this->ticketId($this->agent);

        foreach ([['GET', ''], ['POST', '/replies'], ['POST', '/notes'], ['POST', '/close']] as [$method, $tail]) {
            $this->api($method, "/admin/support-tickets/{$id}{$tail}", $this->agent, ['message' => 'x', 'body' => 'x'])->assertForbidden()->assertJsonPath('data.error_code', 'TICKET_OWN');
        }
    }

    public function test_each_action_needs_its_permission(): void
    {
        $id     = $this->ticketId($this->user);
        $reader = $this->staff(['admin.support-tickets.index'], 'Reader');

        $this->api('GET', '/admin/support-tickets', $reader)->assertOk();
        $this->api('GET', "/admin/support-tickets/{$id}", $reader)->assertForbidden();
        $this->api('POST', "/admin/support-tickets/{$id}/replies", $reader, ['message' => 'x'])->assertForbidden();
        $this->api('GET', '/admin/support-tickets', $this->user)->assertForbidden();
    }

    public function test_categories_are_managed_and_a_used_one_stays(): void
    {
        $new = (int) $this->api('POST', '/admin/support-ticket-categories', $this->agent, ['name_en' => 'Payments', 'name_ar' => 'المدفوعات'])->assertCreated()->json('data.id');
        $this->api('PUT', "/admin/support-ticket-categories/{$new}", $this->agent, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->api('DELETE', "/admin/support-ticket-categories/{$new}", $this->agent)->assertOk();

        $this->ticketId($this->user);
        $this->api('DELETE', "/admin/support-ticket-categories/{$this->categoryId()}", $this->agent)->assertStatus(422)->assertJsonPath('data.error_code', 'TICKET_CATEGORY_IN_USE');
    }

    public function test_an_answered_ticket_closes_by_itself_after_the_days(): void
    {
        $answered = $this->ticketId($this->user);
        $waiting  = $this->ticketId($this->user);
        $this->api('POST', "/admin/support-tickets/{$answered}/replies", $this->agent, ['message' => 'done'])->assertCreated();
        $status = fn (int $id) => Ticket::query()->find($id)->status->value;

        $this->later(days: 6);
        $this->artisan('support-tickets:auto-close')->assertSuccessful();
        $this->assertSame('answered', $status($answered));

        $this->later(days: 2);
        config(['support-tickets.auto_close_days' => 0]);
        $this->artisan('support-tickets:auto-close')->assertSuccessful();
        $this->assertSame('answered', $status($answered));

        config(['support-tickets.auto_close_days' => 7]);
        $this->artisan('support-tickets:auto-close')->assertSuccessful();
        $this->assertSame('closed', $status($answered));
        $this->assertSame('auto', Ticket::query()->find($answered)->closed_by);
        $this->assertSame('open', $status($waiting));
    }

    public function test_the_other_side_is_told_with_the_reference_only(): void
    {
        if (! class_exists(GeneralNotification::class)) {
            $this->markTestSkipped('notifications module not installed');
        }

        Notification::fake();

        $id = $this->ticketId($this->user);
        Notification::assertSentTo($this->agent, GeneralNotification::class, function (GeneralNotification $n): bool {
            $data = $n->toArray($this->agent);

            return $data['payload']['scenario'] === 'support_ticket_new' && ! str_contains(json_encode($data), 'I cannot pay');
        });
        Notification::assertNotSentTo($this->user, GeneralNotification::class);

        $this->api('POST', "/admin/support-tickets/{$id}/notes", $this->agent, ['body' => 'note'])->assertCreated();
        Notification::assertNotSentTo($this->user, GeneralNotification::class);

        $this->api('POST', "/admin/support-tickets/{$id}/replies", $this->agent, ['message' => 'hello'])->assertCreated();
        Notification::assertSentTo($this->user, GeneralNotification::class);
    }
}
