<?php

declare(strict_types=1);

namespace Modules\Chat\Http\Controllers\Admin;

use App\Contracts\Audit\AuditServiceInterface;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Chat\Models\Message;
use Modules\Chat\Models\Thread;
use Modules\Chat\Services\ChatService;
use Modules\Chat\Support\Present;

/** Platform staff (`rbac.auto`: the route name is the permission). Staff read any thread and hide a message; they do not write in it. */
class ChatController
{
    public function __construct(private readonly ChatService $chat) {}

    /** Filters: record_type, record_id, per_page. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['record_type' => ['sometimes', 'string', 'max:60'], 'record_id' => ['sometimes', 'integer'], 'per_page' => ['sometimes', 'integer', 'min:1']]);

        $page = Thread::query()->whereNotNull('last_message_id')
            ->when($request->query('record_type'), fn ($q, $v) => $q->where('record_type', $v))
            ->when($request->query('record_id'), fn ($q, $v) => $q->where('record_id', $v))
            ->orderByDesc('last_message_id')
            ->paginate(max(1, min(100, (int) $request->query('per_page', '20'))));

        return json([
            'items' => $page->getCollection()->map(fn (Thread $t) => Present::thread($t))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Same poll parameters as the client; text and files of deleted and hidden messages are shown, with the flags. */
    public function messages(Request $request, int $thread): JsonResponse
    {
        $params = $request->validate([
            'after_id'      => ['sometimes', 'integer', 'min:0'],
            'before_id'     => ['sometimes', 'integer', 'min:1'],
            'updated_since' => ['sometimes', 'date'],
            'limit'         => ['sometimes', 'integer', 'min:1'],
        ]);

        $result = $this->chat->poll(Thread::query()->findOrFail($thread), $params);

        return json([
            'messages'    => array_map(fn (Message $m) => Present::message($m, null, true), $result['messages']),
            'has_more'    => $result['has_more'],
            'server_time' => $result['server_time'],
        ]);
    }

    /** Body: reason (required). The participants see the message as hidden, without text or files. */
    public function hide(Request $request, int $message): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => __('Reason')]);

        /** @var User $admin */
        $admin = $request->user();
        $model = $this->chat->hide(Message::query()->findOrFail($message), $admin, $data['reason']);

        app(AuditServiceInterface::class)->logAdminAction('chat.message.hidden', ['message_id' => $model->getKey(), 'thread_id' => $model->thread_id, 'reason' => $data['reason']]);

        return json(Present::message($model->load('media'), null, true), __('Message hidden.'));
    }

    public function unhide(Request $request, int $message): JsonResponse
    {
        $model = $this->chat->unhide(Message::query()->findOrFail($message));

        app(AuditServiceInterface::class)->logAdminAction('chat.message.unhidden', ['message_id' => $model->getKey(), 'thread_id' => $model->thread_id]);

        return json(Present::message($model->load('media'), null, true), __('Message shown again.'));
    }
}
