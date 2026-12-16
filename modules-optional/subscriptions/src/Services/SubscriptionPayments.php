<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Services;

use App\Support\Money;
use Illuminate\Support\Facades\Log;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Payments\Services\PaymentService;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Throwable;

/**
 * Everything the subscriptions module asks of payments. A period is a platform sale: one line, VAT per line, no split
 * (`meta.sale` tells the ledger to post sales and VAT payable). Money is moved and posted by payments; this class never
 * posts. **Nothing here may run inside a database transaction**: every method calls a gateway.
 */
class SubscriptionPayments
{
    public function __construct(private readonly PaymentService $payments) {}

    /** The customer pays through the gateway (checkout). The same period and attempt always give the same payment. */
    public function start(Subscription $subscription, SubscriptionPeriod $period, bool $saveCard = false, bool $consent = false): Payment
    {
        $options = $this->options($subscription, $period);

        if ($saveCard) {
            $options += ['save_card' => true, 'consent' => $consent];
        }

        return $this->payments->create($this->amount($period), (string) $period->payment_reference, $subscription->payer, $subscription, $options, []); // [] = all the platform's (a split is required when payments.split is on)
    }

    /** Charge the saved card with nobody present. The same reference is never charged twice (payments' own rule). */
    public function chargeSaved(Subscription $subscription, SubscriptionPeriod $period, PaymentCard $card): Payment
    {
        return $this->payments->chargeSaved($card, $this->amount($period), (string) $period->payment_reference, $subscription, $this->options($subscription, $period), []);
    }

    public function find(SubscriptionPeriod $period): ?Payment
    {
        return $period->payment_reference === null ? null : Payment::query()->where('reference', $period->payment_reference)->first();
    }

    /** A payment that landed on a subscription that cannot take it (expired meanwhile): give the money back, to the original method. */
    public function refundLate(Payment $payment): void
    {
        try {
            $payment = $this->payments->refresh($payment);

            if (in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true) && $payment->refundableMinor() > 0) {
                $this->payments->refund($payment, $payment->reference.':late-refund', null, 'Subscription ended before the payment landed');
            }
        } catch (Throwable $e) {
            Log::error('A late subscription payment could not be refunded; refund it by hand.', ['payment' => $payment->getKey(), 'error' => $e->getMessage()]);
        }
    }

    private function amount(SubscriptionPeriod $period): Money
    {
        return Money::ofMinor($period->total_minor, $period->currency);
    }

    /** @return array{description: string, meta: array<string, mixed>} */
    private function options(Subscription $subscription, SubscriptionPeriod $period): array
    {
        return [
            'description' => 'Subscription #'.$subscription->getKey().' period '.$period->number,
            'meta'        => [
                'sale'            => ['vat_rate' => $period->vat_rate, 'net_minor' => $period->net_minor],
                'subscription_id' => $subscription->getKey(),
                'period'          => $period->number,
            ],
        ];
    }
}
