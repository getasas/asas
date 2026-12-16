<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Console;

use Illuminate\Console\Command;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Services\SubscriptionFlow;
use Throwable;

/**
 * The renewal run, safe to repeat and to run twice at once (every move is under the subscription's row lock and a period
 * is billed once). In order:
 *   1. expire what is over: an unpaid first payment, a cancelled subscription at the end of its period, a past due one after the grace days
 *   2. a trialing or active subscription whose period ended: charge the saved card (renewal=auto), or past due (manual)
 *   3. a past due one whose retry is due: charge again (renewal=auto)
 * One subscription failing never stops the others. Scheduled hourly.
 */
class RenewCommand extends Command
{
    protected $signature = 'subscriptions:renew';

    protected $description = 'Renew, retry and expire subscriptions that are due';

    public function handle(SubscriptionFlow $flow): int
    {
        $auto    = config('subscriptions.renewal') === 'auto';
        $expired = $pastDue = $charged = 0;

        $each = function (array $statuses, \Closure $due, \Closure $act): void {
            Subscription::query()->whereIn('status', array_map(fn (SubscriptionStatus $s) => $s->value, $statuses))->where($due)->orderBy('id')
                ->chunkById(100, function ($rows) use ($act): void {
                    foreach ($rows as $row) {
                        try {
                            $act($row->getKey());
                        } catch (Throwable $e) {
                            report($e);
                        }
                    }
                });
        };

        $each([SubscriptionStatus::Pending], fn ($q) => $q->where('created_at', '<=', now()->subMinutes((int) config('subscriptions.pending_minutes', 60))), function (int $id) use ($flow, &$expired): void {
            $expired += (int) $flow->expireIfDue($id);
        });
        $each([SubscriptionStatus::Cancelled], fn ($q) => $q->where(fn ($w) => $w->whereNull('current_period_end')->orWhere('current_period_end', '<=', now())), function (int $id) use ($flow, &$expired): void {
            $expired += (int) $flow->expireIfDue($id);
        });
        $each([SubscriptionStatus::PastDue], fn ($q) => $q->where('past_due_at', '<=', now()->subDays((int) config('subscriptions.grace_days', 7))), function (int $id) use ($flow, &$expired): void {
            $expired += (int) $flow->expireIfDue($id);
        });

        $each([SubscriptionStatus::Trialing, SubscriptionStatus::Active], fn ($q) => $q->where('current_period_end', '<=', now()), function (int $id) use ($flow, $auto, &$pastDue, &$charged): void {
            $before = Subscription::query()->whereKey($id)->value('status');

            if ($auto) {
                $charged += (int) ($flow->chargeNext($id) !== null);
                // A charge still unresolved a day after the period ended (the bank waits for the customer, or the answer was
                // lost) must not give free access for ever: past due, and the subscriber pays by hand.
                $flow->markPastDue($id, now()->subDay());
            } else {
                $flow->markPastDue($id);
            }

            $pastDue += (int) ($before !== SubscriptionStatus::PastDue->value && Subscription::query()->whereKey($id)->value('status') === SubscriptionStatus::PastDue->value);
        });

        if ($auto) {
            $each([SubscriptionStatus::PastDue], fn ($q) => $q->whereNotNull('next_retry_at')->where('next_retry_at', '<=', now()), function (int $id) use ($flow, &$charged): void {
                $charged += (int) ($flow->chargeNext($id) !== null);
            });
        }

        $this->info("Expired: {$expired}. Past due: {$pastDue}. Charged: {$charged}.");

        return self::SUCCESS;
    }
}
