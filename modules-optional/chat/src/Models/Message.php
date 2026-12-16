<?php

declare(strict_types=1);

namespace Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Media\Traits\HasMedia;

/** One message. Written only by ChatService (fully guarded); a deleted or hidden message keeps its row. */
class Message extends Model
{
    use HasMedia;

    protected $table = 'chat_messages';

    protected $guarded = ['*'];

    protected array $media_keys = [
        'attachments' => [
            'multiple'    => true,
            'max_size_kb' => 10240,
            'extensions'  => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
            'placeholder' => null,
        ],
    ];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'deleted_at' => 'datetime', 'hidden_at' => 'datetime'];
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(Thread::class, 'thread_id');
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /** Deleted or hidden: clients see no text and no files. */
    public function isRemoved(): bool
    {
        return $this->isDeleted() || $this->isHidden();
    }
}
