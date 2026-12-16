<?php

declare(strict_types=1);

namespace Modules\SupportTickets;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\Seeders;
use App\Support\Modules\UserRelations;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\SupportTickets\Console\AutoCloseTicketsCommand;
use Modules\SupportTickets\Database\Seeders\SupportCategorySeeder;
use Modules\SupportTickets\Listeners\NotifyAboutTickets;
use Modules\SupportTickets\Models\Ticket;
use Modules\SupportTickets\Services\TicketService;

class SupportTicketsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'support-tickets';
    }

    protected function moduleCommands(): array
    {
        return [AutoCloseTicketsCommand::class];
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // After the users (order 30 and up), like other content.
        Seeders::add(SupportCategorySeeder::class, 40);

        UserRelations::add('supportTickets', fn (User $user) => $user->hasMany(Ticket::class, 'user_id'));
        AccountEraser::add('support-tickets', fn (User $user) => $this->app->make(TicketService::class)->eraseUser($user));

        Event::subscribe(NotifyAboutTickets::class);

        // Links to other modules (links/<module>/ copied in by the kit when both are installed): each registers its record.
        foreach (['Modules\\SupportTickets\\Links\\BookingTicketSubject'] as $link) {
            if (class_exists($link)) {
                $link::register();
            }
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('support-tickets:auto-close')->daily()->onOneServer()->withoutOverlapping();
        });
    }

    /** Refused at boot, with the reason: an option value that cannot work. */
    private function assertOptions(): void
    {
        $rules = ['reopen_days' => ['7', '30', 'always'], 'auto_close_days' => ['0', '3', '7', '14']];

        foreach ($rules as $key => $allowed) {
            $value = (string) config("support-tickets.{$key}");

            if (! in_array($value, $allowed, true)) {
                throw new \RuntimeException('SUPPORT_TICKETS_'.strtoupper($key).' must be one of '.implode(', ', $allowed)." (got [{$value}]).");
            }
        }
    }
}
