<?php

declare(strict_types=1);

namespace Modules\Chat\Http\Controllers\Client;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Chat\Models\Message;
use Modules\Chat\Services\ChatService;
use Modules\Chat\Support\Present;

/**
 * The client side, for customers and provider members alike: who may see a thread is decided by the record's
 * module on every call. {type} is the record's morph alias (`booking`), {id} its id.
 */
class ChatController
{
    public function __construct(private readonly ChatService $chat) {}

    /** GET threads?record_type=&per_page= : my conversations with at least one message, newest first, with unread counts. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['record_type' => ['sometimes', 'string', 'max:60'], 'per_page' => ['sometimes', 'integer', 'min:1']]);

        $user = $this->user($request);
        $page = $this->chat->threadsFor($user, $request->query('record_type'))
            ->paginate(max(1, min((int) config('chat.page_size', 50), (int) $request->query('per_page', '20'))));

        $unread = $this->chat->unreadCounts((int) $user->getKey(), $page->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all());

        return json([
            'items' => $page->getCollection()->map(fn ($t) => Present::thread($t, $unread[(int) $t->getKey()] ?? 0))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** GET unread : one number for the app badge, cheap to poll. */
    public function unread(Request $request): JsonResponse
    {
        return json(['unread' => $this->chat->unreadTotal($this->user($request)), 'server_time' => now()->utc()->toIso8601String()]);
    }

    /** GET {type}/{id} : the record's conversation (made on first open): who, whether it is closed, my unread count. */
    public function show(Request $request, string $type, int $id): JsonResponse
    {
        $user = $this->user($request);

        [$resolver, $record, $participants] = $this->chat->access($user, $type, $id);

        $thread  = $this->chat->thread($type, $id);
        $closing = $this->chat->closing($resolver, $record);

        return json(Present::thread($thread, $this->chat->unreadCounts((int) $user->getKey(), [(int) $thread->getKey()])[(int) $thread->getKey()] ?? 0) + [
            'label'        => $resolver->label($record),
            'my_side'      => $participants[(int) $user->getKey()],
            'closed'       => $closing['closed'],
            'closes_at'    => Present::time($closing['closes_at']),
            'can_edit_for' => (int) config('chat.edit_window_minutes', 15),
            'attachments'  => config('chat.attachments', 'on') === 'on',
        ]);
    }

    /** GET {type}/{id}/messages?after_id=|before_id=|updated_since=&limit= (see ChatService::poll). */
    public function messages(Request $request, string $type, int $id): JsonResponse
    {
        $params = $request->validate([
            'after_id'      => ['sometimes', 'integer', 'min:0'],
            'before_id'     => ['sometimes', 'integer', 'min:1'],
            'updated_since' => ['sometimes', 'date'],
            'limit'         => ['sometimes', 'integer', 'min:1'],
        ]);

        $user = $this->user($request);
        $this->chat->access($user, $type, $id);

        $result = $this->chat->poll($this->chat->thread($type, $id), $params);

        return json([
            'messages'    => array_map(fn (Message $m) => Present::message($m, (int) $user->getKey()), $result['messages']),
            'has_more'    => $result['has_more'],
            'server_time' => $result['server_time'],
        ]);
    }

    /** POST {type}/{id}/messages : body (text, up to 2000 characters) and/or attachments (Media hashes, up to 5). */
    public function send(Request $request, string $type, int $id): JsonResponse
    {
        $data = $request->validate([
            'body'          => ['sometimes', 'nullable', 'string', 'max:'.(int) config('chat.max_length', 2000)],
            'attachments'   => ['sometimes', 'array', 'max:'.(int) config('chat.max_attachments', 5)],
            'attachments.*' => ['string', 'max:255'],
        ], [], [
            'body'          => __('Message text'),
            'attachments'   => __('Attachments'),
            'attachments.*' => __('Attachment'),
        ]);

        $user    = $this->user($request);
        $message = $this->chat->send($user, $type, $id, $data['body'] ?? null, $data['attachments'] ?? []);

        return json(Present::message($message->load('media'), (int) $user->getKey()), __('Message sent.'), headerStatus: 201);
    }

    /** PUT {type}/{id}/messages/{message} : body. Own message, inside the edit window. */
    public function update(Request $request, string $type, int $id, int $message): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:'.(int) config('chat.max_length', 2000)]], [], ['body' => __('Message text')]);
        $user = $this->user($request);

        return json(Present::message($this->chat->edit($user, $type, $id, $message, $data['body'])->load('media'), (int) $user->getKey()), __('Message updated.'));
    }

    /** DELETE {type}/{id}/messages/{message} : own message, inside the window. The row stays; it shows no text. */
    public function destroy(Request $request, string $type, int $id, int $message): JsonResponse
    {
        $user = $this->user($request);

        return json(Present::message($this->chat->delete($user, $type, $id, $message)->load('media'), (int) $user->getKey()), __('Message deleted.'));
    }

    /** POST {type}/{id}/read : message_id optional (default: everything so far). */
    public function read(Request $request, string $type, int $id): JsonResponse
    {
        $data = $request->validate(['message_id' => ['sometimes', 'integer', 'min:1']]);
        $user = $this->user($request);

        $this->chat->access($user, $type, $id);

        return json(['unread' => $this->chat->markRead($user, $this->chat->thread($type, $id), $data['message_id'] ?? null)], __('Marked as read.'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
