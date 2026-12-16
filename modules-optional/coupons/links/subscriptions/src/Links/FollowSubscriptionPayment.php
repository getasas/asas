<?php

declare(strict_types=1);

namespace Modules\Coupons\Links;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Services\CouponCheckout;
use Modules\Coupons\Services\CouponLedger;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Events\PaymentRefunded;
use Modules\Payments\Models\Payment;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Throwable;

/**
 * The payment of a period that took a code: paid confirms the use and records what the platform paid; failed gives the
 * use back; refunded moves the record with the money, and gives the use back when the period was never used (paid after
 * the subscription had ended).
 */
class FollowSubscriptionPayment implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 5;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 120];
    }

    public function handle(PaymentPaid|PaymentFailed|PaymentRefunded $event): void
    {
        try {
            $payment = Payment::query()->find($event->payment->getKey());

            if ($payment === null) {
                return;
            }

            $use = CouponRedemption::query()->where('order_type', SubscriptionCode::ORDER)->where('reference', $payment->reference)->orderByDesc('id')->first();

            if ($use === null) {
                return;
            }

            $checkout = app(CouponCheckout::class);
            $unused   = SubscriptionPeriod::query()->whereKey($use->order_id)->value('status') === SubscriptionPeriod::REFUNDED;

            if ($event instanceof PaymentFailed) {
                if ($use->confirmed_at === null) {
                    $checkout->release($use, 'payment_failed');
                }

                return;
            }

            if ($event instanceof PaymentPaid && ! $unused) {
                $checkout->retake($use); // no-op unless an earlier failure had given it back
                $checkout->confirm($use);
            }

            app(CouponLedger::class)->settle($use, $payment->reference, (int) $payment->amount, (int) $payment->refunded_amount);

            if ($unused) {
                $checkout->release($use, 'refunded_unused');
            }
        } catch (Throwable $e) {
            if (config('queue.default') !== 'sync') {
                throw $e; // the queue retries with backoff
            }

            report($e);
        }
    }
}
