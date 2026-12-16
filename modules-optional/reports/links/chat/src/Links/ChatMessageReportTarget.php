<?php

declare(strict_types=1);

namespace Modules\Reports\Links;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Chat\Models\Message;
use Modules\Chat\Services\ChatService;
use Modules\Reports\Contracts\HidesContent;
use Modules\Reports\Contracts\PresentsReportedContent;
use Modules\Reports\Contracts\ReportTarget;
use Modules\Reports\Support\ReportTargets;

/**
 * reports + chat link: a chat message (alias `chat_message`, chat's) can be reported by a person in its conversation.
 * Copied in only when both modules are installed. Hiding goes through chat's own hide, so participants see "hidden".
 */
final class ChatMessageReportTarget implements HidesContent, PresentsReportedContent, ReportTarget
{
    public static function register(): void
    {
        ReportTargets::register(new self);
    }

    public function alias(): string
    {
        return 'chat_message';
    }

    public function find(int $id): ?Model
    {
        return Message::query()->find($id);
    }

    /** The messages of the conversations this person takes part in, not removed, not their own (chat decides who takes part). */
    public function visible(User $user): Builder
    {
        $threads = app(ChatService::class)->threadsFor($user)->reorder()->select('chat_threads.id');

        return Message::query()->whereNull('deleted_at')->whereNull('hidden_at')->whereIn('thread_id', $threads);
    }

    public function label(Model $model): string
    {
        return __('Chat message #:id', ['id' => $model->getKey()]);
    }

    public function ownerId(Model $model): ?int
    {
        /** @var Message $model */
        return $model->sender_id === null ? null : (int) $model->sender_id;
    }

    public function content(Model $model): array
    {
        /** @var Message $model */
        return ['text' => $model->body, 'sender' => $model->sender_name, 'sent_at' => $model->created_at?->toIso8601String(), 'attachments' => $model->media()->count()];
    }

    public function hide(Model $model, ?User $by, ?string $reason): void
    {
        /** @var Message $model */
        if ($model->isHidden()) {
            return;
        }

        // No admin (the automatic hide) is a blank user: chat keeps `hidden_by` empty.
        app(ChatService::class)->hide($model, $by ?? new User, $reason ?? __('Hidden after reports.'));
    }

    public function restore(Model $model): void
    {
        /** @var Message $model */
        if ($model->isHidden()) {
            app(ChatService::class)->unhide($model);
        }
    }
}
