<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff-only remark on a ticket. The user never sees it. */
class TicketNote extends Model
{
    protected $table = 'support_ticket_notes';

    protected $guarded = ['*'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
