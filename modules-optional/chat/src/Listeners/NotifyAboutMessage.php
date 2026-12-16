<?php

declare(strict_types=1);

namespace Modules\Chat\Listeners;

use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Modules\Chat\Events\MessageSent;
use Modules\Chat\Services\ChatService;

/**
 * Inbox (and push, when notifications has it on) message for the other participants, when the notifications module
 * is installed (nothing happens without it). One per thread per person until that person marks the thread read, or
 * `notify_every_minutes` pass: a chatty thread does not flood a phone, and a quiet one still reaches it. With
 * `notify=private` the text never leaves the app.
 */
class NotifyAboutMessage
{
    public function subscribe(Dispatcher $events): void
    {
        if (! class_exists(GeneralNotification::class)) {
            return;
        }

        $events->listen(MessageSent::class, [$this, 'handle']);
    }

    public function handle(MessageSent $event): void
    {
        $mode = (string) config('chat.notify', 'private');

        if ($mode === 'off' || $event->recipients === []) {
            return;
        }

        $message = $event->message;
        $text    = __('New message on :label.', ['label' => $event->label]);

        if ($mode === 'preview' && ! $message->isRemoved() && filled($message->body)) {
            $text = $event->label.': '.mb_substr((string) $message->body, 0, 80);
        }

        $ttl = now()->addMinutes(max(1, (int) config('chat.notify_every_minutes', 30)));

        foreach (User::query()->whereIn('id', $event->recipients)->get() as $user) {
            // Cache::add is atomic: only the first message since the last read gets through.
            if (! Cache::add(ChatService::notifiedKey((int) $event->thread->getKey(), (int) $user->getKey()), 1, $ttl)) {
                continue;
            }

            $user->notify(new GeneralNotification($text, [
                'scenario' => 'chat_message',
                'channels' => ['database'],
                'meta'     => ['notification_type' => 'chat', 'thread_id' => $event->thread->getKey(), 'record_type' => $event->thread->record_type, 'record_id' => (int) $event->thread->record_id],
            ]));
        }
    }
}
