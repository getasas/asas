<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Media\Models\Media;
use Modules\SupportTickets\Enums\TicketPriority;
use Modules\SupportTickets\Enums\TicketStatus;
use Modules\SupportTickets\Events\TicketAutoClosed;
use Modules\SupportTickets\Events\TicketOpened;
use Modules\SupportTickets\Events\TicketReplied;
use Modules\SupportTickets\Exceptions\TicketException;
use Modules\SupportTickets\Models\Ticket;
use Modules\SupportTickets\Models\TicketMessage;
use Modules\SupportTickets\Models\TicketNote;
use Modules\SupportTickets\SupportTickets;

/**
 * All of the module's rules. Every change of status goes through change(), which locks the ticket row, so a reply,
 * a close and the auto-close command never overwrite each other.
 */
class TicketService
{
    public function __construct(private readonly SupportStaff $staff) {}

    /** A ticket of this user, or 404. */
    public function ownedBy(User $user, int $ticketId): Ticket
    {
        return Ticket::query()->where('user_id', $user->getKey())->whereKey($ticketId)->first() ?? throw TicketException::notFound();
    }

    // ---- the user -------------------------------------------------------------------------------------------

    /** @param  array{subject: string, category_id: int, message: string, attachments?: list<string>, record_type?: ?string, record_id?: ?int, client_token?: ?string}  $data */
    public function open(User $user, array $data): Ticket
    {
        $token = $data['client_token'] ?? null;

        if ($token !== null && ($existing = $this->byToken($user, $token))) {
            return $existing;
        }

        [$recordType, $recordId] = $this->record($user, $data['record_type'] ?? null, isset($data['record_id']) ? (int) $data['record_id'] : null);

        $limit = (int) config('support-tickets.open_limit', 10);

        if ($limit > 0 && Ticket::query()->where('user_id', $user->getKey())->where('status', '<>', TicketStatus::Closed->value)->count() >= $limit) {
            throw TicketException::openLimit($limit);
        }

        [$body, $hashes] = $this->content($user, $data['message'], $data['attachments'] ?? []);

        try {
            $ticket = DB::transaction(function () use ($user, $data, $token, $recordType, $recordId, $body, $hashes): Ticket {
                $ticket = new Ticket;
                $ticket->forceFill([
                    'user_id'         => $user->getKey(),
                    'category_id'     => (int) $data['category_id'],
                    'subject'         => trim($data['subject']),
                    'status'          => TicketStatus::Open,
                    'priority'        => TicketPriority::Normal,
                    'record_type'     => $recordType,
                    'record_id'       => $recordId,
                    'client_token'    => $token,
                    'last_message_at' => now(),
                ])->save();

                $this->write($ticket, $user, false, $body, $hashes, null);

                return $ticket;
            });
        } catch (QueryException $e) {
            // The same request sent twice at once: the other one made the ticket.
            return ($token !== null ? $this->byToken($user, $token) : null) ?? throw $e;
        }

        event(new TicketOpened($ticket));

        return $ticket;
    }

    /** @param  list<string>  $hashes */
    public function reply(User $user, Ticket $ticket, ?string $body, array $hashes = [], ?string $token = null): TicketMessage
    {
        if ($token !== null && ($existing = $this->messageByToken($ticket, $user, $token))) {
            return $existing;
        }

        if (! $ticket->userCanReply()) {
            throw TicketException::closed();
        }

        [$body, $hashes] = $this->content($user, $body, $hashes);

        [$message, $new] = $this->change($ticket, function (Ticket $locked) use ($user, $body, $hashes, $token): array {
            if ($token !== null && ($existing = $this->messageByToken($locked, $user, $token))) {
                return [$existing, false];
            }

            // Asked again on the locked row: it may have been closed for good while we checked the files.
            if (! $locked->userCanReply()) {
                throw TicketException::closed();
            }

            $locked->forceFill(['status' => TicketStatus::Open, 'closed_at' => null, 'closed_by' => null, 'last_message_at' => now()])->save();

            return [$this->write($locked, $user, false, $body, $hashes, $token), true];
        });

        if ($new) {
            event(new TicketReplied($ticket->refresh(), false));
        }

        return $message;
    }

    // ---- staff ----------------------------------------------------------------------------------------------

    /** Staff do not read the notes of, answer or reorder a ticket they opened themselves. */
    public function assertNotOwn(User $admin, Ticket $ticket): void
    {
        if ((int) $ticket->user_id === (int) $admin->getKey()) {
            throw TicketException::ownTicket();
        }
    }

    /** @param  list<string>  $hashes */
    public function staffReply(User $admin, Ticket $ticket, ?string $body, array $hashes = [], ?string $token = null): TicketMessage
    {
        $this->assertNotOwn($admin, $ticket);

        if ($token !== null && ($existing = $this->messageByToken($ticket, $admin, $token))) {
            return $existing;
        }

        [$body, $hashes] = $this->content($admin, $body, $hashes, throttle: false);

        [$message, $new] = $this->change($ticket, function (Ticket $locked) use ($admin, $body, $hashes, $token): array {
            if ($token !== null && ($existing = $this->messageByToken($locked, $admin, $token))) {
                return [$existing, false];
            }

            $locked->forceFill([
                'status'              => TicketStatus::Answered,
                'closed_at'           => null,
                'closed_by'           => null,
                'last_message_at'     => now(),
                'last_staff_reply_at' => now(),
            ])->save();

            return [$this->write($locked, $admin, true, $body, $hashes, $token), true];
        });

        if ($new) {
            event(new TicketReplied($ticket->refresh(), true));
        }

        return $message;
    }

    /** Closing a closed ticket changes nothing. */
    public function close(Ticket $ticket, string $by): Ticket
    {
        $this->change($ticket, function (Ticket $locked) use ($by): void {
            if ($locked->status !== TicketStatus::Closed) {
                $locked->forceFill(['status' => TicketStatus::Closed, 'closed_at' => now(), 'closed_by' => $by])->save();
            }
        });

        return $ticket->refresh();
    }

    /** Staff only; the user reopens by replying. A ticket that is not closed stays as it is. */
    public function reopen(User $admin, Ticket $ticket): Ticket
    {
        $this->assertNotOwn($admin, $ticket);

        $this->change($ticket, function (Ticket $locked): void {
            if ($locked->status === TicketStatus::Closed) {
                $locked->forceFill(['status' => TicketStatus::Open, 'closed_at' => null, 'closed_by' => null])->save();
            }
        });

        return $ticket->refresh();
    }

    public function note(User $admin, Ticket $ticket, string $body): TicketNote
    {
        $this->assertNotOwn($admin, $ticket);

        $note = new TicketNote;
        $note->forceFill(['ticket_id' => $ticket->getKey(), 'author_id' => $admin->getKey(), 'body' => trim($body)])->save();

        return $note;
    }

    public function assign(User $admin, Ticket $ticket, ?int $assigneeId): Ticket
    {
        $this->assertNotOwn($admin, $ticket);

        if ($assigneeId !== null && ($assigneeId === (int) $ticket->user_id || ! $this->staff->canBeAssigned($assigneeId))) {
            throw TicketException::badAssignee();
        }

        $ticket->forceFill(['assignee_id' => $assigneeId])->save();

        return $ticket->refresh();
    }

    /** @param  array{priority?: string, category_id?: int}  $data */
    public function update(User $admin, Ticket $ticket, array $data): Ticket
    {
        $this->assertNotOwn($admin, $ticket);

        $ticket->forceFill(array_intersect_key($data, ['priority' => true, 'category_id' => true]))->save();

        return $ticket->refresh();
    }

    /** Closes the ticket if it still waits for the user and support last answered at or before $cutoff. */
    public function autoClose(Ticket $ticket, CarbonInterface $cutoff): bool
    {
        $closed = $this->change($ticket, function (Ticket $locked) use ($cutoff): bool {
            if ($locked->status !== TicketStatus::Answered || $locked->last_staff_reply_at === null || $locked->last_staff_reply_at->gt($cutoff)) {
                return false;
            }

            $locked->forceFill(['status' => TicketStatus::Closed, 'closed_at' => now(), 'closed_by' => 'auto'])->save();

            return true;
        });

        if ($closed) {
            event(new TicketAutoClosed($ticket->refresh()));
        }

        return $closed;
    }

    // ---- inside ---------------------------------------------------------------------------------------------

    /** Runs $change on the locked row, in one transaction. */
    private function change(Ticket $ticket, callable $change): mixed
    {
        return DB::transaction(function () use ($ticket, $change) {
            $locked = Ticket::query()->lockForUpdate()->find($ticket->getKey()) ?? throw TicketException::notFound();

            return $change($locked);
        });
    }

    private function byToken(User $user, string $token): ?Ticket
    {
        return Ticket::query()->where('user_id', $user->getKey())->where('client_token', $token)->first();
    }

    private function messageByToken(Ticket $ticket, User $author, string $token): ?TicketMessage
    {
        return TicketMessage::query()->where('ticket_id', $ticket->getKey())->where('author_id', $author->getKey())->where('client_token', $token)->first();
    }

    /** @return array{0: ?string, 1: ?int} */
    private function record(User $user, ?string $type, ?int $id): array
    {
        if ($type === null || $id === null) {
            return [null, null];
        }

        $subject = SupportTickets::subject($type);

        if ($subject === null || ! $subject->accessible((int) $user->getKey(), $id)) {
            throw TicketException::badRecord();
        }

        return [$type, $id];
    }

    /**
     * Text and files of a new message, checked. A file is accepted only when it is an unattached upload of this
     * sender and an image or a PDF. The user's messages are rate limited, staff's are not.
     *
     * @param  list<string>  $hashes
     * @return array{0: ?string, 1: list<string>}
     */
    private function content(User $sender, ?string $body, array $hashes, bool $throttle = true): array
    {
        $body   = $body === null ? null : trim($body);
        $body   = $body === '' ? null : $body;
        $hashes = array_values(array_unique($hashes));

        if ($body === null && $hashes === []) {
            throw TicketException::empty();
        }

        if (count($hashes) > (int) config('support-tickets.max_attachments', 5)) {
            throw TicketException::badAttachment();
        }

        foreach ($hashes as $hash) {
            $media = Media::query()->where('hash', $hash)->first();
            $mime  = (string) ($media->mime_type ?? '');

            $ok = $media !== null
                && $media->model_type                           === null && $media->model_id === null
                && (string) ($media->meta['uploader_id'] ?? '') === (string) $sender->getKey()
                && (str_starts_with($mime, 'image/') || $mime === 'application/pdf');

            if (! $ok) {
                throw TicketException::badAttachment();
            }
        }

        if ($throttle) {
            $this->throttle($sender);
        }

        return [$body, $hashes];
    }

    /** @param  list<string>  $hashes */
    private function write(Ticket $ticket, User $author, bool $staff, ?string $body, array $hashes, ?string $token): TicketMessage
    {
        $message = new TicketMessage;
        $message->forceFill([
            'ticket_id'    => $ticket->getKey(),
            'author_id'    => $author->getKey(),
            'is_staff'     => $staff,
            'body'         => $body,
            'client_token' => $token,
        ])->save();

        if ($hashes !== []) {
            $message->attachMediaByHash($hashes, 'attachments');
        }

        return $message;
    }

    private function throttle(User $user): void
    {
        $max = (int) config('support-tickets.rate_limit_per_minute', 10);

        if ($max <= 0) {
            return;
        }

        $key = 'support-tickets-send:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw TicketException::tooMany(RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, 60);
    }

    // ---- account deletion -----------------------------------------------------------------------------------

    /** The person's own tickets go, with their files; what they wrote as staff stays without their name. */
    public function eraseUser(User $user): void
    {
        foreach (Ticket::query()->where('user_id', $user->getKey())->get() as $ticket) {
            // One by one: deleting a message model removes its files.
            $ticket->messages()->get()->each->delete();
            $ticket->delete();
        }

        TicketMessage::query()->where('author_id', $user->getKey())->update(['author_id' => null]);
        TicketNote::query()->where('author_id', $user->getKey())->update(['author_id' => null]);
        Ticket::query()->where('assignee_id', $user->getKey())->update(['assignee_id' => null]);
    }
}
