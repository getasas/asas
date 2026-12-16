<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Listeners;

use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Contracts\Events\Dispatcher;
use Modules\SupportTickets\Events\TicketAutoClosed;
use Modules\SupportTickets\Events\TicketOpened;
use Modules\SupportTickets\Events\TicketReplied;
use Modules\SupportTickets\Models\Ticket;
use Modules\SupportTickets\Services\SupportStaff;

/**
 * Inbox (and push, when notifications has it on) messages, when the notifications module is installed; nothing
 * happens without it. A notification carries the ticket's reference only, never its subject or a message, and is
 * written in the reader's own language. Internal notes notify nobody.
 */
class NotifyAboutTickets
{
    public function __construct(private readonly SupportStaff $staff) {}

    public function subscribe(Dispatcher $events): void
    {
        if (! class_exists(GeneralNotification::class)) {
            return;
        }

        $events->listen(TicketOpened::class, [$this, 'opened']);
        $events->listen(TicketReplied::class, [$this, 'replied']);
        $events->listen(TicketAutoClosed::class, [$this, 'autoClosed']);
    }

    public function opened(TicketOpened $event): void
    {
        $ticket = $event->ticket;

        foreach ($this->staff->inbox() as $holder) {
            if ((int) $holder->getKey() === (int) $ticket->user_id) {
                continue;
            }

            $this->send($holder, $ticket, __('New support ticket :reference.', ['reference' => $ticket->reference()], $holder->preferredLocale()), 'support_ticket_new');
        }
    }

    public function replied(TicketReplied $event): void
    {
        $ticket = $event->ticket;

        if ($event->byStaff) {
            if ($user = $ticket->user) {
                $this->send($user, $ticket, __('Support replied to your ticket :reference.', ['reference' => $ticket->reference()], $user->preferredLocale()), 'support_ticket_answered');
            }

            return;
        }

        // The assignee while they can still answer, else everybody who can.
        $readers = $ticket->assignee !== null && $this->staff->canBeAssigned((int) $ticket->assignee_id)
            ? collect([$ticket->assignee])
            : $this->staff->inbox()->reject(fn (User $u) => (int) $u->getKey() === (int) $ticket->user_id);

        foreach ($readers as $reader) {
            $this->send($reader, $ticket, __('New reply on support ticket :reference.', ['reference' => $ticket->reference()], $reader->preferredLocale()), 'support_ticket_reply');
        }
    }

    public function autoClosed(TicketAutoClosed $event): void
    {
        $ticket = $event->ticket;

        if ($user = $ticket->user) {
            $this->send($user, $ticket, __('Your support ticket :reference was closed because there was no reply.', ['reference' => $ticket->reference()], $user->preferredLocale()), 'support_ticket_closed');
        }
    }

    private function send(User $to, Ticket $ticket, string $text, string $scenario): void
    {
        $to->notify(new GeneralNotification($text, [
            'scenario' => $scenario,
            'channels' => ['database'],
            'meta'     => ['notification_type' => 'support_ticket', 'ticket_id' => $ticket->getKey(), 'reference' => $ticket->reference()],
        ]));
    }
}
