<?php

declare(strict_types=1);

namespace Modules\Chat\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Chat\Chat;
use Modules\Chat\Contracts\ChatRecord;
use Modules\Chat\Events\MessageSent;
use Modules\Chat\Exceptions\ChatException;
use Modules\Chat\Models\Message;
use Modules\Chat\Models\Read;
use Modules\Chat\Models\Thread;
use Modules\Media\Models\Media;

/**
 * All of chat's rules. Every client entry point goes through access(): the record's module says who takes part
 * right now, anyone else gets 404 (the thread is not revealed). Nothing about participants is stored.
 */
class ChatService
{
    /**
     * The record, its resolver and the participants, for a user who takes part. Anything else is a 404.
     *
     * @return array{0: ChatRecord, 1: Model, 2: array<int, string>}
     */
    public function access(User $user, string $type, int $recordId): array
    {
        $context = $this->context($type, $recordId);

        if (! array_key_exists((int) $user->getKey(), $context[2])) {
            throw ChatException::notFound();
        }

        return $context;
    }

    /** @return array{0: ChatRecord, 1: Model, 2: array<int, string>} */
    public function context(string $type, int $recordId): array
    {
        // Asked fresh on every call, never remembered: access must follow the record's membership at this moment
        // (a long-running worker would otherwise keep a removed member's access). Each endpoint asks once.
        $resolver = Chat::resolver($type);
        $record   = $resolver->find($recordId) ?? throw ChatException::notFound();

        return [$resolver, $record, $resolver->participants($record)];
    }

    /** The thread of a record, made on first use. Race-safe through the unique key. */
    public function thread(string $type, int $recordId): Thread
    {
        $find = fn () => Thread::query()->where('record_type', $type)->where('record_id', $recordId)->first();

        if ($thread = $find()) {
            return $thread;
        }

        try {
            return Thread::query()->forceCreate(['record_type' => $type, 'record_id' => $recordId]);
        } catch (QueryException) {
            return $find() ?? throw ChatException::notFound();
        }
    }

    /** @return array{closed: bool, closes_at: ?CarbonImmutable} */
    public function closing(ChatRecord $resolver, Model $record): array
    {
        $hours    = (int) config('chat.close_after_hours', 72);
        $closedAt = $resolver->closedAt($record);

        if ($hours <= 0 || $closedAt === null) {
            return ['closed' => false, 'closes_at' => null];
        }

        $at = CarbonImmutable::instance($closedAt)->addHours($hours);

        return ['closed' => ! $at->isFuture(), 'closes_at' => $at];
    }

    // ---- sending --------------------------------------------------------------------------------------------

    /** @param  list<string>  $hashes */
    public function send(User $user, string $type, int $recordId, ?string $body, array $hashes = []): Message
    {
        [$resolver, $record, $participants] = $this->access($user, $type, $recordId);

        if ($this->closing($resolver, $record)['closed']) {
            throw ChatException::closed();
        }

        // Hooks another module added (none by default): they may refuse the message, also the first one of a thread.
        Chat::assertCanSend($user, $participants, $type, $recordId);

        $body   = $body === null ? null : trim($body);
        $hashes = array_values(array_unique($hashes));

        if (($body === null || $body === '') && $hashes === []) {
            throw ChatException::empty();
        }

        if ($hashes !== [] && config('chat.attachments', 'on') !== 'on') {
            throw ChatException::attachmentsOff();
        }

        $media = $this->attachments($user, $hashes);

        $this->throttle($user);

        $thread  = $this->thread($type, $recordId);
        $message = DB::transaction(function () use ($user, $thread, $participants, $body, $hashes, $media): Message {
            $message = new Message;
            $message->forceFill([
                'thread_id'   => $thread->getKey(),
                'sender_id'   => $user->getKey(),
                'sender_name' => mb_substr((string) ($user->full_name ?? $user->name ?? '#'.$user->getKey()), 0, 150),
                'sender_side' => $participants[(int) $user->getKey()],
                'body'        => $body === '' ? null : $body,
            ])->save();

            if ($media !== []) {
                $message->attachMediaByHash($hashes, 'attachments');
            }

            $thread->forceFill(['last_message_id' => $message->getKey(), 'last_message_at' => $message->created_at])->save();

            return $message;
        });

        $recipients = array_values(array_filter(array_map('intval', array_keys($participants)), fn (int $id) => $id !== (int) $user->getKey()));
        $recipients = Chat::recipientsFor($user, $recipients, $type, $recordId);

        event(new MessageSent($message, $thread, $recipients, $resolver->label($record)));

        return $message->refresh();
    }

    /** A hash is accepted only for an unattached upload of this sender, of an allowed kind. @param  list<string>  $hashes @return list<Media> */
    private function attachments(User $user, array $hashes): array
    {
        if (count($hashes) > (int) config('chat.max_attachments', 5)) {
            throw ChatException::badAttachment();
        }

        $found = [];

        foreach ($hashes as $hash) {
            $media = Media::query()->where('hash', $hash)->first();
            $mime  = (string) ($media->mime_type ?? '');

            $ok = $media !== null
                && $media->model_type                           === null && $media->model_id === null
                && (string) ($media->meta['uploader_id'] ?? '') === (string) $user->getKey()
                && (str_starts_with($mime, 'image/') || $mime === 'application/pdf');

            if (! $ok) {
                throw ChatException::badAttachment();
            }

            $found[] = $media;
        }

        return $found;
    }

    private function throttle(User $user): void
    {
        $max = (int) config('chat.rate_limit_per_minute', 30);

        if ($max <= 0) {
            return;
        }

        $key = 'chat-send:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ChatException::tooMany(RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, 60);
    }

    // ---- changing a message --------------------------------------------------------------------------------

    public function edit(User $user, string $type, int $recordId, int $messageId, string $body): Message
    {
        $message = $this->ownMessage($user, $type, $recordId, $messageId);
        $body    = trim($body);

        if ($body === '') {
            throw ChatException::empty();
        }

        $message->forceFill(['body' => $body, 'edited_at' => now()])->save();

        return $message->refresh();
    }

    public function delete(User $user, string $type, int $recordId, int $messageId): Message
    {
        $message = $this->ownMessage($user, $type, $recordId, $messageId);
        $message->forceFill(['deleted_at' => now()])->save();

        return $message->refresh();
    }

    /** Own, live, inside the window, thread not closed. */
    private function ownMessage(User $user, string $type, int $recordId, int $messageId): Message
    {
        [$resolver, $record] = $this->access($user, $type, $recordId);

        $thread  = $this->thread($type, $recordId);
        $message = Message::query()->where('thread_id', $thread->getKey())->whereKey($messageId)->first() ?? throw ChatException::notFound();

        if ((int) $message->sender_id !== (int) $user->getKey()) {
            throw ChatException::notYours();
        }

        $window = (int) config('chat.edit_window_minutes', 15);

        if ($this->closing($resolver, $record)['closed']) {
            throw ChatException::closed();
        }

        if ($message->isRemoved() || $window <= 0 || $message->created_at->copy()->addMinutes($window)->isPast()) {
            throw ChatException::windowClosed();
        }

        return $message;
    }

    // ---- reading -----------------------------------------------------------------------------------------------

    /**
     * Messages of a thread, oldest first, at most page_size. Pick one mode:
     *  - nothing: the latest page; before_id: the page before that message (history);
     *  - after_id: what is new since that message;
     *  - updated_since: every message created, edited, deleted or hidden since that time (a superset of after_id).
     *
     * @param  array{after_id?: ?int, before_id?: ?int, updated_since?: ?string, limit?: ?int}  $params
     * @return array{messages: list<Message>, has_more: bool, server_time: string}
     */
    public function poll(Thread $thread, array $params): array
    {
        $size  = max(1, min((int) config('chat.page_size', 50), (int) ($params['limit'] ?? config('chat.page_size', 50))));
        $query = Message::query()->where('thread_id', $thread->getKey())->with('media');

        $afterId = $params['after_id']      ?? null;
        $before  = $params['before_id']     ?? null;
        $since   = $params['updated_since'] ?? null;

        if ($since !== null) {
            $query->where('updated_at', '>=', CarbonImmutable::parse($since)->utc())->orderBy('id');
        } elseif ($afterId !== null) {
            $query->where('id', '>', $afterId)->orderBy('id');
        } else {
            $query->when($before !== null, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id');
        }

        $rows    = $query->limit($size + 1)->get();
        $hasMore = $rows->count() > $size;
        $rows    = $rows->take($size);

        if ($since === null && $afterId === null) {
            $rows = $rows->reverse();
        }

        return ['messages' => $rows->values()->all(), 'has_more' => $hasMore, 'server_time' => now()->utc()->toIso8601String()];
    }

    /** Marks everything up to message_id (default: the newest) as read. The pointer never moves back. Returns the unread count left. */
    public function markRead(User $user, Thread $thread, ?int $messageId = null): int
    {
        $latest = (int) Message::query()->where('thread_id', $thread->getKey())->max('id');
        $upTo   = min($messageId ?? $latest, $latest);

        $read = Read::query()->where('thread_id', $thread->getKey())->where('user_id', $user->getKey())->first();

        if ($read === null) {
            try {
                (new Read)->forceFill(['thread_id' => $thread->getKey(), 'user_id' => $user->getKey(), 'last_read_message_id' => $upTo])->save();
            } catch (QueryException) {
                // Two requests made the first pointer together: the other one won, move it forward below.
                $read = Read::query()->where('thread_id', $thread->getKey())->where('user_id', $user->getKey())->first();
            }
        }

        if ($read !== null && $upTo > (int) $read->last_read_message_id) {
            // Forward only, in one statement: a slower older request can never move the pointer back.
            Read::query()->whereKey($read->getKey())->where('last_read_message_id', '<', $upTo)->update(['last_read_message_id' => $upTo]);
        }

        // Reading is what re-arms the new-message notification.
        Cache::forget(self::notifiedKey((int) $thread->getKey(), (int) $user->getKey()));

        return (int) ($this->unreadCounts((int) $user->getKey(), [(int) $thread->getKey()])[(int) $thread->getKey()] ?? 0);
    }

    public static function notifiedKey(int $threadId, int $userId): string
    {
        return "chat:notified:{$threadId}:{$userId}";
    }

    /**
     * Unread messages per thread for one person: sent by someone else, after their pointer, not deleted, not hidden.
     *
     * @param  list<int>  $threadIds
     * @return array<int, int> thread id => count (threads with none are absent)
     */
    public function unreadCounts(int $userId, array $threadIds): array
    {
        if ($threadIds === []) {
            return [];
        }

        return DB::table('chat_messages as m')
            ->leftJoin('chat_reads as r', fn ($j) => $j->on('r.thread_id', '=', 'm.thread_id')->where('r.user_id', '=', $userId))
            ->whereIn('m.thread_id', $threadIds)
            ->whereRaw('m.id > COALESCE(r.last_read_message_id, 0)')
            ->where(fn ($q) => $q->whereNull('m.sender_id')->orWhere('m.sender_id', '<>', $userId))
            ->whereNull('m.deleted_at')->whereNull('m.hidden_at')
            ->groupBy('m.thread_id')
            ->selectRaw('m.thread_id as thread_id, COUNT(*) as unread')
            ->pluck('unread', 'thread_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    /** The threads (with at least one message) of the records this user takes part in, newest activity first. One query per record type. */
    public function threadsFor(User $user, ?string $type = null): Builder
    {
        $aliases = $type !== null ? array_values(array_intersect(Chat::aliases(), [$type])) : Chat::aliases();

        return Thread::query()->whereNotNull('last_message_id')
            ->where(function ($q) use ($aliases, $user): void {
                $q->whereRaw('1 = 0');

                foreach ($aliases as $alias) {
                    $records = Chat::resolver($alias)->recordsFor((int) $user->getKey());
                    $q->orWhere(fn ($w) => $w->where('record_type', $alias)->whereIn('record_id', $records->select($records->getModel()->getQualifiedKeyName())));
                }
            })
            ->orderByDesc('last_message_id');
    }

    /** Unread messages over all the user's threads (the app badge). */
    public function unreadTotal(User $user): int
    {
        $ids = $this->threadsFor($user)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_sum($this->unreadCounts((int) $user->getKey(), $ids));
    }

    // ---- admin ---------------------------------------------------------------------------------------------

    public function hide(Message $message, User $admin, string $reason): Message
    {
        $message->forceFill(['hidden_at' => now(), 'hidden_by' => $admin->getKey(), 'hidden_reason' => mb_substr($reason, 0, 500)])->save();

        return $message->refresh();
    }

    public function unhide(Message $message): Message
    {
        $message->forceFill(['hidden_at' => null, 'hidden_by' => null, 'hidden_reason' => null])->save();

        return $message->refresh();
    }
}
