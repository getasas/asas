<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Console;

use Illuminate\Console\Command;
use Modules\SupportTickets\Enums\TicketStatus;
use Modules\SupportTickets\Models\Ticket;
use Modules\SupportTickets\Services\TicketService;

/** Closes answered tickets the user never came back to (option auto-close-days). Scheduled daily by the module. */
class AutoCloseTicketsCommand extends Command
{
    protected $signature = 'support-tickets:auto-close';

    protected $description = 'Close answered support tickets with no reply from the user';

    public function handle(TicketService $tickets): int
    {
        $days = (int) config('support-tickets.auto_close_days', 7);

        if ($days <= 0) {
            $this->info('Auto-close is off.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days);
        $closed = 0;

        Ticket::query()->where('status', TicketStatus::Answered->value)->where('last_staff_reply_at', '<=', $cutoff)
            ->chunkById(200, function ($chunk) use ($tickets, $cutoff, &$closed): void {
                foreach ($chunk as $ticket) {
                    $closed += $tickets->autoClose($ticket, $cutoff) ? 1 : 0;
                }
            });

        $this->info("Closed {$closed} ticket(s).");

        return self::SUCCESS;
    }
}
