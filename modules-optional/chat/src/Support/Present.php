<?php

declare(strict_types=1);

namespace Modules\Chat\Support;

use Carbon\CarbonInterface;
use Modules\Chat\Models\Message;
use Modules\Chat\Models\Thread;

/** How the API shows a message and a thread. Times are UTC ISO 8601 (the clients localize). */
final class Present
{
    public static function time(?CarbonInterface $time): ?string
    {
        return $time?->copy()->utc()->toIso8601String();
    }

    /**
     * A deleted or hidden message shows no text and no files to clients (`$admin` sees everything, with the flags),
     * and keeps its id and times so cursors and the change feed stay consistent.
     *
     * @return array<string, mixed>
     */
    public static function message(Message $message, ?int $viewerId = null, bool $admin = false): array
    {
        $removed = $message->isRemoved();
        $show    = $admin || ! $removed;

        $row = [
            'id'          => $message->getKey(),
            'thread_id'   => $message->thread_id,
            'sender'      => ['id' => $message->sender_id, 'name' => $message->sender_name, 'side' => $message->sender_side],
            'mine'        => $viewerId !== null && (int) $message->sender_id === $viewerId,
            'body'        => $show ? $message->body : null,
            'attachments' => $show ? $message->media->where('collection', 'attachments')->map(fn ($m) => [
                'hash' => $m->hash, 'url' => $m->url(), 'name' => $m->original_name, 'mime_type' => $m->mime_type, 'size' => (int) $m->size,
            ])->values()->all() : [],
            'edited'     => $message->edited_at !== null,
            'deleted'    => $message->isDeleted(),
            'hidden'     => $message->isHidden(),
            'created_at' => self::time($message->created_at),
            'updated_at' => self::time($message->updated_at),
        ];

        if ($admin) {
            $row['hidden_reason'] = $message->hidden_reason;
            $row['hidden_by']     = $message->hidden_by;
        }

        return $row;
    }

    /** @return array<string, mixed> */
    public static function thread(Thread $thread, int $unread = 0): array
    {
        return [
            'id'              => $thread->getKey(),
            'record'          => ['type' => $thread->record_type, 'id' => (int) $thread->record_id],
            'last_message_id' => $thread->last_message_id,
            'last_message_at' => self::time($thread->last_message_at),
            'unread'          => $unread,
        ];
    }
}
