<?php

declare(strict_types=1);

namespace Modules\Bookings\Console;

use App\Notifications\GeneralNotification;
use Illuminate\Console\Command;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Support\Present;

/**
 * Reminds the customer of an accepted booking `bookings.reminder_hours` before it starts (0 turns it off), once
 * (`reminded_at`). Needs the notifications module; without it nothing is sent and nothing is marked, so installing
 * it later starts the reminders. Scheduled every ten minutes.
 */
class RemindCommand extends Command
{
    protected $signature = 'bookings:remind';

    protected $description = 'Remind customers of bookings that start soon';

    public function handle(): int
    {
        $hours = (int) config('bookings.reminder_hours', 24);

        if ($hours < 1 || ! class_exists(GeneralNotification::class)) {
            $this->info('Reminders are off.');

            return self::SUCCESS;
        }

        $sent = 0;

        Booking::query()->with('customer', 'provider')->where('status', BookingStatus::Accepted->value)->whereNull('reminded_at')
            ->where('starts_at', '>', now())->where('starts_at', '<=', now()->addHours($hours))->orderBy('id')
            ->chunkById(200, function ($bookings) use (&$sent): void {
                foreach ($bookings as $booking) {
                    if ($booking->customer === null) {
                        continue;
                    }

                    $booking->customer->notify(new GeneralNotification(
                        __('Reminder: your booking at :provider is on :time.', ['provider' => $booking->provider?->name_en ?: $booking->provider?->name_ar, 'time' => Present::readable($booking->starts_at)]),
                        ['scenario' => 'booking_reminder', 'channels' => ['database'], 'meta' => ['notification_type' => 'booking', 'booking_id' => $booking->getKey()]],
                    ));
                    $booking->forceFill(['reminded_at' => now()])->save();
                    $sent++;
                }
            });

        $this->info("Reminders sent: {$sent}.");

        return self::SUCCESS;
    }
}
