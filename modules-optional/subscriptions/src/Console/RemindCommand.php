<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Console;

use Illuminate\Console\Command;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Support\Calendar;
use Modules\Subscriptions\Support\Notices;

/**
 * Tells the paying user the period is ending, `subscriptions.reminder_days` before the end (default 7 and 1), each step
 * once per period (`reminded_period`, `reminded_days`). Sent for a trial and for manual renewal; not for a subscriber
 * whose saved card is charged by itself. Needs notifications; without it nothing is sent and nothing is marked.
 */
class RemindCommand extends Command
{
    protected $signature = 'subscriptions:remind';

    protected $description = 'Remind subscribers that their period is ending';

    public function handle(): int
    {
        $steps = Calendar::days(config('subscriptions.reminder_days', '7,1')); // largest first

        if ($steps === [] || ! Notices::available()) {
            $this->info('Reminders are off.');

            return self::SUCCESS;
        }

        $auto = config('subscriptions.renewal') === 'auto';
        $sent = 0;

        Subscription::query()->with('payer')->whereIn('status', [SubscriptionStatus::Trialing->value, SubscriptionStatus::Active->value])
            ->where('current_period_end', '>', now())->where('current_period_end', '<=', now()->addDays($steps[0]))->orderBy('id')
            ->chunkById(200, function ($rows) use ($steps, $auto, &$sent): void {
                foreach ($rows as $subscription) {
                    if ($auto && $subscription->payment_card_id !== null && $subscription->status === SubscriptionStatus::Active) {
                        continue; // charged by itself
                    }

                    $left = (int) ceil(now()->diffInHours($subscription->current_period_end, true) / 24);
                    $fits = array_filter($steps, fn (int $d) => $d >= $left);
                    $step = $fits === [] ? null : min($fits);

                    $already = $subscription->reminded_period === $subscription->period_number && $subscription->reminded_days !== null;

                    if ($step === null || ($already && $step >= $subscription->reminded_days)) {
                        continue;
                    }

                    Notices::send($subscription, 'subscription_ending', __('Your subscription ends on :date. Renew to keep your plan.', ['date' => $subscription->current_period_end->toDateString()]));
                    $subscription->forceFill(['reminded_period' => $subscription->period_number, 'reminded_days' => $step])->save();
                    $sent++;
                }
            });

        $this->info("Reminders sent: {$sent}.");

        return self::SUCCESS;
    }
}
