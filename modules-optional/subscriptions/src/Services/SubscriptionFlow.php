<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Services;

use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ledger\Support\VatLine;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Subscriptions\Contracts\PeriodCode;
use Modules\Subscriptions\Enums\SubscriptionStatus as S;
use Modules\Subscriptions\Events\SubscriptionCancelled;
use Modules\Subscriptions\Events\SubscriptionExpired;
use Modules\Subscriptions\Events\SubscriptionPastDue;
use Modules\Subscriptions\Events\SubscriptionRenewed;
use Modules\Subscriptions\Events\SubscriptionStarted;
use Modules\Subscriptions\Exceptions\SubscriptionException;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Modules\Subscriptions\Support\Calendar;
use Throwable;

/**
 * The only writer of subscriptions. Every move takes the row lock and goes through the status machine; events fire after
 * commit. Gateway calls (SubscriptionPayments) never run inside a transaction.
 *
 * Money: a period is billed once (unique subscription + number), its payment reference is
 * `subscription:{id}:period:{n}:{attempt}`; a failed payment makes the next attempt a new reference, a crash or a
 * double run reuses the same one, and payments never charges one reference twice.
 */
class SubscriptionFlow
{
    public function __construct(private readonly SubscriptionPayments $payments, private readonly PeriodCode $codes) {}

    /**
     * Subscribe. With a trial the subscription is trialing at once (no payment). Without one it is pending and the first
     * period's payment is returned for the customer to pay; when paid the subscription becomes active.
     *
     * A code the payer typed lowers the first payment; it is refused unless a module takes codes (PeriodCode), and a
     * trial takes none.
     *
     * @return array{0: Subscription, 1: ?Payment}
     */
    public function subscribe(Plan $plan, Model $subscriber, User $payer, bool $saveCard = false, bool $consent = false, ?string $code = null): array
    {
        $auto = config('subscriptions.renewal') === 'auto';
        $code = $this->typed($code);

        [$subscription, $period] = DB::transaction(function () use ($plan, $subscriber, $payer, $auto, $saveCard, $consent, $code): array {
            // One buyer at a time: this serialises two requests of the same payer, so one subscriber gets one subscription.
            User::query()->whereKey($payer->getKey())->lockForUpdate()->first();

            $plan = Plan::query()->find($plan->getKey());

            if ($plan === null || ! $plan->isActive()) {
                throw SubscriptionException::planUnavailable();
            }

            $live = Subscription::query()->where('subscriber_type', $subscriber->getMorphClass())->where('subscriber_id', $subscriber->getKey())
                ->whereIn('status', S::liveValues())->exists();

            if ($live) {
                throw SubscriptionException::alreadySubscribed();
            }

            $trialDays = $this->trialDays($plan, $subscriber);

            if ($trialDays > 0 && $code !== null) {
                throw SubscriptionException::codeOnTrial();
            }

            if ($trialDays === 0 && $auto && ! ($saveCard && $consent)) {
                throw SubscriptionException::needsCard();
            }

            $subscription = new Subscription;
            $subscription->forceFill([
                'plan_id'         => $plan->getKey(),
                'subscriber_type' => $subscriber->getMorphClass(),
                'subscriber_id'   => $subscriber->getKey(),
                'payer_id'        => $payer->getKey(),
                'status'          => $trialDays > 0 ? S::Trialing : S::Pending,
                'period_number'   => 0,
            ]);
            $this->snapshot($subscription, $plan);

            if ($trialDays > 0) {
                $subscription->forceFill(['trial_ends_at' => now()->addDays($trialDays), 'current_period_start' => now(), 'current_period_end' => now()->addDays($trialDays)]);
            }

            $subscription->save();

            if ($trialDays > 0) {
                event(new SubscriptionStarted($subscription));

                return [$subscription, null];
            }

            return [$subscription, $this->openPeriod($subscription, $code)];
        });

        if ($period === null) {
            return [$subscription, null];
        }

        try {
            return [$subscription, $this->payments->start($subscription, $period, $saveCard, $consent)];
        } catch (Throwable $e) {
            // A gateway that does not answer does not land here: payments keeps that payment in doubt and returns it, and the
            // subscription stays pending with it (a late success on this period's reference activates it, or is refunded by
            // periodPaid when the subscription expired meanwhile). What throws is a create that never began (a clear refusal,
            // payments misconfigured, a card-consent refusal): payments removed its row, so nothing of the attempt stays (no
            // row, no event, no "ended" notice). rollBack() keeps a subscription that has a payment. The caller shows the error.
            $this->rollBack($subscription);

            throw $e;
        }
    }

    /**
     * Manual renewal: the payment of the next period (a new one only when the last attempt failed). Also the way to retry
     * a first payment that has not been paid yet. A payment still in doubt (its create got no answer) is not failed, so
     * the same reference is asked again: payments looks the charge up and never calls the gateway's create twice.
     */
    public function pay(Subscription $subscription, bool $saveCard = false, bool $consent = false, ?string $code = null): Payment
    {
        $code = $this->typed($code);

        $period = DB::transaction(function () use ($subscription, $code): SubscriptionPeriod {
            $locked = $this->lock($subscription);

            if (! in_array($locked->status, [S::Pending, S::Trialing, S::Active, S::PastDue], true)) {
                throw SubscriptionException::illegalMove($locked->status, S::Active);
            }

            return $this->openPeriod($locked, $code);
        });

        return $this->payments->start($subscription->refresh(), $period, $saveCard, $consent);
    }

    /** A period's payment is paid: move the subscription (idempotent: a repeated event changes nothing). */
    public function periodPaid(Payment $payment): void
    {
        $period = SubscriptionPeriod::query()->where('payment_reference', $payment->reference)->first();

        if ($period === null) {
            return;
        }

        $late = DB::transaction(function () use ($period, $payment): bool {
            $subscription = $this->lock(Subscription::query()->findOrFail($period->subscription_id));
            $period       = SubscriptionPeriod::query()->lockForUpdate()->findOrFail($period->getKey());

            if ($period->status === SubscriptionPeriod::PAID || $period->status === SubscriptionPeriod::REFUNDED) {
                return false;
            }

            // Expired (the hold ran out) or cancelled (the customer left): the money has no period to buy. Give it back.
            if (in_array($subscription->status, [S::Expired, S::Cancelled], true)) {
                $period->forceFill(['status' => SubscriptionPeriod::REFUNDED])->save();

                return true;
            }

            $first = $subscription->status === S::Pending;
            $start = $first ? now() : ($subscription->current_period_end ?? now());
            $end   = Calendar::add($start, $subscription->period, $subscription->period_days);

            $period->forceFill(['status' => SubscriptionPeriod::PAID, 'starts_at' => $start, 'ends_at' => $end, 'paid_at' => now()])->save();

            $subscription->forceFill([
                'status'               => S::Active,
                'period_number'        => max($subscription->period_number, $period->number),
                'current_period_start' => $start,
                'current_period_end'   => $end,
                'retry_count'          => 0,
                'next_retry_at'        => null,
                'past_due_at'          => null,
                'payment_card_id'      => PaymentCard::query()->where('payment_id', $payment->getKey())->value('id') ?? $subscription->payment_card_id,
            ])->save();

            event($first ? new SubscriptionStarted($subscription) : new SubscriptionRenewed($subscription));

            return false;
        });

        if ($late) {
            $this->payments->refundLate($payment);
        }
    }

    /** A period's payment failed. A first payment that fails leaves nothing held; a renewal is the renew command's business. */
    public function periodFailed(Payment $payment): void
    {
        $period = SubscriptionPeriod::query()->where('payment_reference', $payment->reference)->first();

        if ($period === null) {
            return;
        }

        DB::transaction(function () use ($period): void {
            $subscription = $this->lock(Subscription::query()->findOrFail($period->subscription_id));
            $period       = SubscriptionPeriod::query()->lockForUpdate()->findOrFail($period->getKey());

            if ($period->status !== SubscriptionPeriod::PENDING) {
                return;
            }

            $period->forceFill(['status' => SubscriptionPeriod::FAILED])->save();

            if ($subscription->status === S::Pending) {
                $this->move($subscription, S::Expired, ['expired_at' => now()]);
                event(new SubscriptionExpired($subscription));
            }
        });
    }

    public function cancel(Subscription $subscription): Subscription
    {
        return DB::transaction(function () use ($subscription): Subscription {
            $locked = $this->lock($subscription);

            if ($locked->status === S::Cancelled) {
                return $locked; // already cancelled: nothing to do, nothing fired twice
            }

            $this->move($locked, S::Cancelled, ['cancel_at_period_end' => true, 'cancelled_at' => now(), 'next_plan_id' => null, 'next_retry_at' => null]);
            event(new SubscriptionCancelled($locked));

            return $locked;
        });
    }

    /** Take a cancelled subscription back, while the period it paid for is still running. */
    public function resume(Subscription $subscription): Subscription
    {
        return DB::transaction(function () use ($subscription): Subscription {
            $locked = $this->lock($subscription);

            if ($locked->status !== S::Cancelled || ! ($locked->current_period_end?->isFuture() ?? false)) {
                throw SubscriptionException::illegalMove($locked->status, S::Active);
            }

            $back = $locked->period_number === 0 && $locked->trial_ends_at?->isFuture() ? S::Trialing : S::Active;

            $this->move($locked, $back, ['cancel_at_period_end' => false, 'cancelled_at' => null]);

            return $locked;
        });
    }

    /** The plan changes at the next renewal (no proration). The same plan as now clears a change that was waiting. */
    public function changePlan(Subscription $subscription, Plan $plan): Subscription
    {
        return DB::transaction(function () use ($subscription, $plan): Subscription {
            $locked = $this->lock($subscription);

            if (! in_array($locked->status, [S::Trialing, S::Active, S::PastDue], true)) {
                throw SubscriptionException::cannotChangePlan($locked->status);
            }

            if (! $plan->isActive() && $plan->getKey() !== $locked->plan_id) {
                throw SubscriptionException::planUnavailable();
            }

            if ($plan->currency !== $locked->currency) {
                throw SubscriptionException::invalid('SUBSCRIPTION_CURRENCY_MISMATCH', __('The plan must be in the same currency.'));
            }

            $locked->forceFill(['next_plan_id' => $plan->getKey() === $locked->plan_id ? null : $plan->getKey()])->save();

            return $locked;
        });
    }

    // ------------------------------------------------------------------ renewal (called by subscriptions:renew)

    /** Expire what has reached its end, if it is due under the lock. Returns true when it expired. */
    public function expireIfDue(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $locked = Subscription::query()->lockForUpdate()->find($id);

            if ($locked === null) {
                return false;
            }

            $due = match ($locked->status) {
                S::Pending   => $locked->created_at->lte(now()->subMinutes((int) config('subscriptions.pending_minutes', 60))),
                S::Cancelled => $locked->current_period_end === null || $locked->current_period_end->lte(now()),
                S::PastDue   => $locked->past_due_at !== null && $locked->past_due_at->lte(now()->subDays((int) config('subscriptions.grace_days', 7))),
                default      => false,
            };

            if (! $due) {
                return false;
            }

            $this->move($locked, S::Expired, ['expired_at' => now(), 'next_retry_at' => null]);
            event(new SubscriptionExpired($locked));

            return true;
        });
    }

    /** The paid period ended without a renewal: past due, the grace days begin. */
    public function markPastDue(int $id, ?CarbonInterface $endedBefore = null): void
    {
        DB::transaction(function () use ($id, $endedBefore): void {
            $locked = Subscription::query()->lockForUpdate()->find($id);

            if ($locked === null || ! in_array($locked->status, [S::Trialing, S::Active], true) || ($locked->current_period_end?->isFuture() ?? true)) {
                return;
            }

            if ($endedBefore !== null && $locked->current_period_end->gt($endedBefore)) {
                return;
            }

            $this->move($locked, S::PastDue, ['past_due_at' => now()]);
            event(new SubscriptionPastDue($locked));
        });
    }

    /**
     * Charge the next period to the saved card (automatic renewal), when it is due: the period ended, or a retry is
     * due. Safe to run twice at the same time: the row lock and the unique period make one charge.
     * Returns the payment status it ended with, or null when nothing was charged.
     */
    public function chargeNext(int $id): ?PaymentStatus
    {
        $prepared = DB::transaction(function () use ($id): ?array {
            $locked = Subscription::query()->lockForUpdate()->find($id);

            if ($locked === null || ! $this->dueForCharge($locked)) {
                return null;
            }

            $card = $locked->payment_card_id ? PaymentCard::query()->find($locked->payment_card_id) : null;

            if ($card === null || $card->isExpired()) {
                $locked->forceFill(['next_retry_at' => null])->save();

                return ['none', $locked, null, null]; // no card to charge: the subscriber pays by hand
            }

            // Still active, yet this period's charge was declined: another run is moving it to past due right now. A new attempt is only for a retry that is due.
            if ($locked->status !== S::PastDue && $this->lastChargeDeclined($locked)) {
                return null;
            }

            return ['charge', $locked, $this->openPeriod($locked), $card];
        });

        if ($prepared === null) {
            return null;
        }

        [$what, $subscription, $period, $card] = $prepared;

        if ($what === 'none') {
            $this->markPastDue($id);

            return null;
        }

        // Someone is already on this attempt (a parallel run, a charge in doubt, a bank waiting for the customer): never ask again.
        $existing = $this->payments->find($period);

        if ($existing !== null) {
            if ($existing->status === PaymentStatus::Paid) {
                $this->periodPaid($existing); // the winner has not moved the subscription yet: idempotent
            }

            return $existing->status;
        }

        try {
            $payment = $this->payments->chargeSaved($subscription, $period, $card);
        } catch (Throwable $e) {
            Log::warning('A subscription renewal could not be charged.', ['subscription' => $id, 'error' => $e->getMessage()]);
            $this->chargeFailed($id, $period);

            return PaymentStatus::Failed;
        }

        match ($payment->status) {
            PaymentStatus::Paid   => $this->periodPaid($payment),
            PaymentStatus::Failed => $this->chargeFailed($id, $period),
            default               => null, // pending (the bank wants the customer, or in doubt): payments settles it, we never charge again
        };

        return $payment->status;
    }

    // ------------------------------------------------------------------ internals

    private function dueForCharge(Subscription $subscription): bool
    {
        return match ($subscription->status) {
            S::Trialing, S::Active => $subscription->current_period_end !== null && $subscription->current_period_end->lte(now()),
            S::PastDue             => $subscription->next_retry_at      !== null && $subscription->next_retry_at->lte(now()),
            default                => false,
        };
    }

    /** A declined charge: past due (grace begins), and the next try on the retry schedule. */
    private function chargeFailed(int $id, SubscriptionPeriod $period): void
    {
        $this->markPastDue($id);

        DB::transaction(function () use ($id, $period): void {
            $locked = Subscription::query()->lockForUpdate()->find($id);

            if ($locked === null || $locked->status !== S::PastDue) {
                return;
            }

            // a retry is already waiting in the future: a parallel run counted this same decline, do not count it twice
            if ($locked->next_retry_at !== null && $locked->next_retry_at->gt(now())) {
                return;
            }

            SubscriptionPeriod::query()->whereKey($period->getKey())->where('status', SubscriptionPeriod::PENDING)->update(['status' => SubscriptionPeriod::FAILED]);

            $steps = array_reverse(Calendar::days(config('subscriptions.retry_days', '1,3,5'))); // smallest first
            $next  = $steps[$locked->retry_count] ?? null;

            $locked->forceFill(['retry_count' => $locked->retry_count + 1, 'next_retry_at' => $next === null ? null : now()->addDays($next)])->save();
        });
    }

    /**
     * The row of the next period, made under the subscription's lock (the caller holds it): created once with its price
     * from the snapshot (a waiting plan change is applied here), or reused. A failed or voided payment makes a new
     * attempt with a new reference. Callers then ask payments with the period's reference, which is idempotent.
     *
     * A code is taken only while no payment exists for the reference: a new period or a new attempt. A new attempt
     * starts at the full price again, so a code must be typed again.
     */
    private function openPeriod(Subscription $subscription, ?string $code = null): SubscriptionPeriod
    {
        $number = $subscription->period_number + 1;
        $period = SubscriptionPeriod::query()->where('subscription_id', $subscription->getKey())->where('number', $number)->lockForUpdate()->first();

        if ($period === null) {
            if ($subscription->next_plan_id !== null) {
                $next = Plan::query()->find($subscription->next_plan_id);

                if ($next !== null) {
                    $this->snapshot($subscription, $next);
                }

                $subscription->forceFill(['plan_id' => $next?->getKey() ?? $subscription->plan_id, 'next_plan_id' => null])->save();
            }

            $line = VatLine::fromNet(Money::ofMinor($subscription->price_minor, $subscription->currency), $subscription->vat_rate);

            $period = new SubscriptionPeriod;
            $period->forceFill([
                'subscription_id'   => $subscription->getKey(),
                'number'            => $number,
                'status'            => SubscriptionPeriod::PENDING,
                'net_minor'         => $line->net->minor,
                'vat_minor'         => $line->vat->minor,
                'total_minor'       => $line->gross->minor,
                'currency'          => $subscription->currency,
                'vat_rate'          => $subscription->vat_rate,
                'attempts'          => 1,
                'payment_reference' => self::reference($subscription, $number, 1),
            ])->save();

            if ($code !== null) {
                $this->discount($subscription, $period, $code);
            }

            return $period;
        }

        $existing = $period->payment_reference === null ? null : Payment::query()->where('reference', $period->payment_reference)->first();

        if ($existing !== null && in_array($existing->status, [PaymentStatus::Failed, PaymentStatus::Voided], true)) {
            $attempts = $period->attempts + 1;
            $period->forceFill(['status' => SubscriptionPeriod::PENDING, 'attempts' => $attempts, 'payment_reference' => self::reference($subscription, $number, $attempts)])->save();
            $this->fullPrice($subscription, $period);
            $existing = null;
        }

        if ($code !== null) {
            if ($existing === null) {
                $this->fullPrice($subscription, $period);
                $this->discount($subscription, $period, $code);
            } elseif (! $this->codes->holds($period, $code)) {
                throw SubscriptionException::paymentOpen();
            }
        }

        return $period;
    }

    /** The code of the request, or null; refused at once when no module takes codes. */
    private function typed(?string $code): ?string
    {
        if ($code === null || trim($code) === '') {
            return null;
        }

        $this->codes->assertAccepted();

        return $code;
    }

    /** Give back a code the period holds and set the period's full price again. */
    private function fullPrice(Subscription $subscription, SubscriptionPeriod $period): void
    {
        $this->codes->release($period);
        $this->price($subscription, $period, 0);
    }

    private function discount(Subscription $subscription, SubscriptionPeriod $period, string $code): void
    {
        $payer = User::query()->findOrFail($subscription->payer_id);

        $this->price($subscription, $period, $this->codes->apply($payer, $code, $period));
    }

    private function price(Subscription $subscription, SubscriptionPeriod $period, int $off): void
    {
        $line = VatLine::fromNet(Money::ofMinor($subscription->price_minor - $off, $subscription->currency), $period->vat_rate);

        $period->forceFill(['net_minor' => $line->net->minor, 'vat_minor' => $line->vat->minor, 'total_minor' => $line->gross->minor])->save();
    }

    private function lastChargeDeclined(Subscription $subscription): bool
    {
        $period = SubscriptionPeriod::query()->where('subscription_id', $subscription->getKey())->where('number', $subscription->period_number + 1)->first();

        if ($period === null || $period->payment_reference === null) {
            return false;
        }

        $payment = Payment::query()->where('reference', $period->payment_reference)->first();

        return $payment !== null && in_array($payment->status, [PaymentStatus::Failed, PaymentStatus::Voided], true);
    }

    public static function reference(Subscription $subscription, int $number, int $attempt): string
    {
        return 'subscription:'.$subscription->getKey().':period:'.$number.':'.$attempt;
    }

    /** What the plan costs and gives, as it is now, kept on the subscription. */
    private function snapshot(Subscription $subscription, Plan $plan): void
    {
        $subscription->forceFill([
            'price_minor'        => $plan->price_minor,
            'currency'           => $plan->currency,
            'vat_rate'           => (string) config('project.vat_rate', '0'),
            'period'             => $plan->period,
            'period_days'        => $plan->period_days,
            'commission_percent' => $plan->commission_percent,
            'features'           => $plan->features,
        ]);

        if ($subscription->exists) {
            $subscription->save();
        }
    }

    private function trialDays(Plan $plan, Model $subscriber): int
    {
        $mode = (string) config('subscriptions.trial', 'once');

        if ($mode === 'off' || $plan->trial_days < 1) {
            return 0;
        }

        $had = Subscription::query()->where('subscriber_type', $subscriber->getMorphClass())->where('subscriber_id', $subscriber->getKey())
            ->whereNotNull('trial_ends_at')->when($mode === 'per-plan', fn ($q) => $q->where('plan_id', $plan->getKey()))->exists();

        return $had ? 0 : $plan->trial_days;
    }

    private function lock(Subscription $subscription): Subscription
    {
        return Subscription::query()->lockForUpdate()->findOrFail($subscription->getKey());
    }

    /** @param array<string, mixed> $values */
    private function move(Subscription $subscription, S $to, array $values = []): void
    {
        if (! $subscription->status->canMoveTo($to)) {
            throw SubscriptionException::illegalMove($subscription->status, $to);
        }

        $subscription->forceFill(['status' => $to] + $values)->save();
    }

    /** Deletes a subscription whose first payment could not even be created (its periods go with it). Only while it is still pending and has no payment. */
    private function rollBack(Subscription $subscription): void
    {
        DB::transaction(function () use ($subscription): void {
            $locked = Subscription::query()->lockForUpdate()->find($subscription->getKey());

            if ($locked === null || $locked->status !== S::Pending) {
                return;
            }

            $hasPayment = Payment::query()->whereIn('reference', SubscriptionPeriod::query()->where('subscription_id', $locked->getKey())->pluck('payment_reference')->filter())->exists();

            if (! $hasPayment) {
                SubscriptionPeriod::query()->where('subscription_id', $locked->getKey())->get()->each(fn (SubscriptionPeriod $period) => $this->codes->release($period));
                $locked->delete();
            }
        });
    }
}
