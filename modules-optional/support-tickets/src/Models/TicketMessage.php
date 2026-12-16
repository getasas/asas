<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Media\Traits\HasMedia;

/** One message of a ticket. Written only by TicketService (fully guarded). */
class TicketMessage extends Model
{
    use HasMedia;

    protected $table = 'support_ticket_messages';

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
        return ['is_staff' => 'boolean'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
