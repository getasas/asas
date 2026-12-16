<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the support tickets module: a machine code, a message and the HTTP status. */
final class TicketException extends DomainException
{
    /** Also what somebody else's ticket answers: it is not revealed. */
    public static function notFound(): self
    {
        return new self('TICKET_NOT_FOUND', __('Ticket not found.'), 404);
    }

    public static function closed(): self
    {
        return new self('TICKET_CLOSED', __('This ticket is closed. Please open a new one.'), 422);
    }

    public static function empty(): self
    {
        return new self('TICKET_EMPTY_MESSAGE', __('Write a message or attach a file.'), 422);
    }

    public static function badAttachment(): self
    {
        return new self('TICKET_BAD_ATTACHMENT', __('An attachment is not valid. Upload it again.'), 422);
    }

    /** One answer for a type that is not installed, a record that does not exist and a record of somebody else. */
    public static function badRecord(): self
    {
        return new self('TICKET_BAD_RECORD', __('This record cannot be attached to the ticket.'), 422);
    }

    public static function openLimit(int $limit): self
    {
        return new self('TICKET_OPEN_LIMIT', __('You already have :limit open tickets. Close one before opening another.', ['limit' => $limit]), 422);
    }

    public static function tooMany(int $seconds): self
    {
        return new self('TICKET_RATE_LIMITED', __('You are sending too fast. Try again in :seconds seconds.', ['seconds' => $seconds]), 429, ['retry_after' => $seconds]);
    }

    public static function ownTicket(): self
    {
        return new self('TICKET_OWN', __('You cannot handle your own ticket.'), 403);
    }

    public static function badAssignee(): self
    {
        return new self('TICKET_BAD_ASSIGNEE', __('This person cannot be assigned to the ticket.'), 422);
    }

    public static function categoryInUse(): self
    {
        return new self('TICKET_CATEGORY_IN_USE', __('This category has tickets. Turn it off instead of deleting it.'), 422);
    }
}
