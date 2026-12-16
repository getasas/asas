<?php

declare(strict_types=1);

namespace Modules\Chat\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the chat module: a machine code, a message and the HTTP status. */
final class ChatException extends DomainException
{
    /** Also what a non-participant gets: the thread is not revealed. */
    public static function notFound(): self
    {
        return new self('CHAT_NOT_FOUND', __('Conversation not found.'), 404);
    }

    public static function closed(): self
    {
        return new self('CHAT_THREAD_CLOSED', __('This conversation is closed.'), 403);
    }

    /** A hook of another module stopped the message. The reason is not told: the sender must not learn why. */
    public static function refused(): self
    {
        return new self('CHAT_SEND_REFUSED', __('This message could not be sent.'), 403);
    }

    public static function windowClosed(): self
    {
        return new self('CHAT_EDIT_WINDOW_CLOSED', __('This message can no longer be changed.'), 403);
    }

    public static function notYours(): self
    {
        return new self('CHAT_NOT_YOUR_MESSAGE', __('You can only change your own messages.'), 403);
    }

    public static function empty(): self
    {
        return new self('CHAT_EMPTY_MESSAGE', __('Write a message or attach a file.'), 422);
    }

    public static function attachmentsOff(): self
    {
        return new self('CHAT_ATTACHMENTS_OFF', __('Attachments are not allowed in this chat.'), 422);
    }

    public static function badAttachment(): self
    {
        return new self('CHAT_BAD_ATTACHMENT', __('An attachment is not valid. Upload it again.'), 422);
    }

    public static function tooMany(int $seconds): self
    {
        return new self('CHAT_RATE_LIMITED', __('You are sending too fast. Try again in :seconds seconds.', ['seconds' => $seconds]), 429, ['retry_after' => $seconds]);
    }
}
