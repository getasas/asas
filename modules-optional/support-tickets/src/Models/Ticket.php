<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\SupportTickets\Enums\TicketPriority;
use Modules\SupportTickets\Enums\TicketStatus;

/** One request for help. Written only by TicketService (fully guarded). */
class Ticket extends Model
{
    protected $table = 'support_tickets';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status'              => TicketStatus::class,
            'priority'            => TicketPriority::class,
            'last_message_at'     => 'datetime',
            'last_staff_reply_at' => 'datetime',
            'closed_at'           => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'category_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id')->orderBy('id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(TicketNote::class, 'ticket_id')->orderBy('id');
    }

    /** What the user quotes on the phone or in an e-mail. */
    public function reference(): string
    {
        return 'TK-'.str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT);
    }

    /** May the user still write? A closed ticket takes a reply only inside the reopen window. */
    public function userCanReply(): bool
    {
        if ($this->status !== TicketStatus::Closed) {
            return true;
        }

        $days = (string) config('support-tickets.reopen_days', '7');

        if ($days === 'always') {
            return true;
        }

        return $this->closed_at !== null && $this->closed_at->copy()->addDays((int) $days)->isFuture();
    }
}
