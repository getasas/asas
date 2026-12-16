<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Models\Payment;
use Modules\Subscriptions\Services\SubscriptionFlow;
use Throwable;

/**
 * Moves a subscription when the payment of one of its periods changes (registered only when payments is installed).
 * Queued, so the webhook answers at once. It acts only on `subscription:` references and reads the status from our own
 * table; SubscriptionFlow owns the moves (row lock, once per period), so a repeated or late event changes nothing.
 */
class HandlePaymentEvent implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 5;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 120];
    }

    public function handle(PaymentPaid|PaymentFailed $event): void
    {
        try {
            $payment = Payment::query()->find($event->payment->getKey());

            if ($payment === null || ! str_starts_with((string) $payment->reference, 'subscription:')) {
                return;
            }

            $flow = app(SubscriptionFlow::class);

            match ($payment->status) {
                PaymentStatus::Paid   => $flow->periodPaid($payment),
                PaymentStatus::Failed => $flow->periodFailed($payment),
                default               => null,
            };
        } catch (Throwable $e) {
            if (config('queue.default') !== 'sync') {
                throw $e; // the queue retries with backoff
            }

            $this->failed($event, $e);
        }
    }

    public function failed(PaymentPaid|PaymentFailed $event, Throwable $e): void
    {
        Log::error('Subscription payment event could not be applied.', ['payment' => $event->payment->getKey(), 'error' => $e->getMessage()]);
    }
}
