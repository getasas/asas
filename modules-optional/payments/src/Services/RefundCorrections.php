<?php

declare(strict_types=1);

namespace Modules\Payments\Services;

use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\Exceptions\IdempotencyConflict;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Exceptions\ChargebackNotAllowed;
use Modules\Payments\Exceptions\InvalidSplit;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Support\Reference;

/**
 * What an admin sets right on a succeeded refund of a split payment, after checking the gateway dashboard. The kit
 * cannot learn these from Tap yet (its documentation is silent on a refund after the destination was paid out and on
 * a dashboard refund; council 2026-12-13-provider-debt):
 *  - postSplit: a refund made in the gateway dashboard has no split; the admin gives each destination's share and
 *    whether the gateway took it from the destination (`borne: provider`, its earnings go down) or from the platform
 *    (`borne: platform`, the provider owes it). The rest is the platform's part.
 *  - borneByPlatform: an app refund's destination share that the gateway did not take back from the destination: the
 *    provider keeps it and owes the platform the same.
 */
class RefundCorrections
{
    public function __construct(private readonly PaymentLedger $postings) {}

    /**
     * @param  list<array{destination: string, amount: Money, borne?: string}>  $shares
     */
    public function postSplit(PaymentRefund $refund, array $shares): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $shares): PaymentRefund {
            $payment = Payment::query()->lockForUpdate()->findOrFail($refund->payment_id);
            $row     = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->getKey());
            $rows    = $payment->splits()->get()->keyBy('destination');

            if ($row->status !== RefundStatus::Succeeded || $rows->isEmpty()) {
                throw new ChargebackNotAllowed(__('Only a succeeded refund of a split payment can be given a split.'));
            }

            $wanted = [];
            $sum    = 0;

            foreach ($shares as $share) {
                $destination = (string) $share['destination'];
                $minor       = $share['amount']->minor;
                $borne       = $share['borne'] ?? 'provider';

                if (! $rows->has($destination) || isset($wanted[$destination])) {
                    throw new InvalidSplit(__('Unknown or repeated destination :destination.', ['destination' => $destination]));
                }

                if (! in_array($borne, ['provider', PaymentLedger::BORNE_BY_PLATFORM], true) || $share['amount']->currency !== $row->currency) {
                    throw new InvalidSplit(__('Each share needs an amount in the payment currency and borne: provider or platform.'));
                }

                if ($minor < 0 || $minor > $rows[$destination]->refundableMinor()) {
                    throw new InvalidSplit(__('The refund takes more from :destination than it has left.', ['destination' => $destination]));
                }

                $wanted[$destination] = ['destination' => $destination, 'amount' => $minor] + ($borne === PaymentLedger::BORNE_BY_PLATFORM ? ['borne' => $borne] : []);
                $sum += $minor;
            }

            if ($sum > $row->amount) {
                throw new InvalidSplit(__('The split of the refund is more than the refund; pass the split of the refund.'));
            }

            ksort($wanted);
            $wanted = array_values(array_filter($wanted, fn (array $share) => $share['amount'] > 0));

            if ($row->splits !== null) {
                if ($row->splits == $wanted) { // the same split again: a replay, nothing to post
                    return $row;
                }

                throw new ChargebackNotAllowed(__('This refund already has a split.'), 'PAYMENT_REFUND_SPLIT_KNOWN', 409);
            }

            $row->forceFill(['splits' => $wanted])->save();

            foreach ($wanted as $share) {
                $payment->splits()->where('destination', $share['destination'])->increment('refunded_amount', $share['amount']);
            }

            $this->postings->refundParts($payment, $row);

            // Every refund of the payment now has a split: the payment is no longer flagged.
            if (! $payment->refunds()->where('status', RefundStatus::Succeeded)->whereNull('splits')->exists()) {
                $payment->forceFill(['meta' => array_diff_key($payment->meta ?? [], ['split_refund_unknown' => true]) ?: null])->save();
            }

            return $row;
        });
    }

    /** @return LedgerEntry the posting (the same one on a replay with the same amount) */
    public function borneByPlatform(PaymentRefund $refund, string $destination, ?Money $amount, string $reference, ?string $note = null): LedgerEntry
    {
        Reference::assertValid($reference);

        return DB::transaction(function () use ($refund, $destination, $amount, $reference, $note): LedgerEntry {
            $payment = Payment::query()->lockForUpdate()->findOrFail($refund->payment_id);
            $row     = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->getKey());
            $share   = collect($row->splits ?? [])->firstWhere('destination', $destination);

            if ($row->status !== RefundStatus::Succeeded || $share === null) {
                throw new ChargebackNotAllowed(__('The refund has no succeeded share for :destination.', ['destination' => $destination]));
            }

            if (($share['borne'] ?? null) === PaymentLedger::BORNE_BY_PLATFORM) {
                throw new ChargebackNotAllowed(__('That share is already owed by the provider.'), 'PAYMENT_REFUND_SPLIT_KNOWN', 409);
            }

            $money = $amount ?? Money::ofMinor((int) $share['amount'], $row->currency);

            if ($money->currency !== $row->currency || $money->minor <= 0 || $money->minor > (int) $share['amount']) {
                throw new ChargebackNotAllowed(__('The amount must be more than zero and at most the share of :destination (:share).', ['destination' => $destination, 'share' => $share['amount']]));
            }

            try {
                return $this->postings->refundBorneByPlatform($payment, $row, $destination, $money, $reference, $note);
            } catch (IdempotencyConflict) {
                throw ChargebackNotAllowed::conflict($row->reference.' / '.$destination);
            }
        });
    }
}
