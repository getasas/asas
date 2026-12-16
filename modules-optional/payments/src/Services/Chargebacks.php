<?php

declare(strict_types=1);

namespace Modules\Payments\Services;

use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Events\ChargebackRecorded;
use Modules\Payments\Events\ChargebackWon;
use Modules\Payments\Exceptions\ChargebackNotAllowed;
use Modules\Payments\Exceptions\RefundNotAllowed;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentChargeback;
use Modules\Payments\Support\Reference;

/**
 * Chargebacks, recorded by an admin from the gateway's dispute report (no gateway in the kit sends them yet; Tap's
 * chargeback webhook is not documented). The gateway takes the money back from the platform (Tap: "for the chargebacks
 * the liability will be on the marketplace"), so:
 *  - the amount is no longer refundable (payments.charged_back_amount, and per split);
 *  - each provider owes the platform its own share of it, shared pro rata like a refund (lead, 2026-12-13: its share
 *    only); the platform's part reverses its commission and VAT (a credit note in commission);
 *  - the gateway's chargeback fee is the platform's.
 * A dispute the platform later wins posts it all back except the fee. `reference` is the gateway's dispute id: the same
 * dispute is recorded once; recording it again with the same payment and amount returns the first record.
 */
class Chargebacks
{
    public function __construct(private readonly PaymentService $payments, private readonly PaymentLedger $postings) {}

    /**
     * @param  list<array{destination: string, amount: Money}>|null  $split  the providers' shares, when not pro rata
     */
    public function record(Payment $payment, string $reference, ?Money $amount = null, int $feeMinor = 0, ?string $reason = null, ?User $by = null, ?array $split = null): PaymentChargeback
    {
        Reference::assertValid($reference);

        if ($feeMinor < 0) {
            throw new ChargebackNotAllowed(__('The chargeback fee cannot be negative.'));
        }

        $existing = PaymentChargeback::query()->where('reference', $reference)->first();

        if ($existing) {
            return $this->sameOrConflict($existing, $payment, $amount);
        }

        try {
            return DB::transaction(function () use ($payment, $reference, $amount, $feeMinor, $reason, $by, $split): PaymentChargeback {
                $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

                if (! $locked->status->isRefundable()) {
                    throw new ChargebackNotAllowed(__('Only a paid payment can have a chargeback.'));
                }

                if ($locked->refunds()->where('status', RefundStatus::Pending)->exists()) {
                    throw RefundNotAllowed::inProgress();
                }

                if ($amount !== null && $amount->currency !== $locked->currency) {
                    throw new ChargebackNotAllowed(__('The chargeback currency must be the payment currency.'));
                }

                $minor = $amount?->minor ?? $locked->refundableMinor();

                if ($minor <= 0 || $minor > $locked->refundableMinor()) {
                    throw new ChargebackNotAllowed(__('The chargeback is more than what is left of the payment (:left).', ['left' => $locked->refundableMinor()]));
                }

                $shares = $this->payments->refundSplit($locked, $minor, $split);

                $chargeback = PaymentChargeback::query()->forceCreate([
                    'payment_id'  => $locked->getKey(),
                    'reference'   => $reference,
                    'amount'      => $minor,
                    'fee'         => $feeMinor,
                    'currency'    => $locked->currency,
                    'splits'      => $shares,
                    'status'      => PaymentChargeback::LOST,
                    'reason'      => $reason !== null ? mb_substr($reason, 0, 255) : null,
                    'recorded_by' => $by?->getKey(),
                ]);

                $locked->forceFill(['charged_back_amount' => (int) $locked->charged_back_amount + $minor])->save();

                foreach ($shares ?? [] as $share) {
                    $locked->splits()->where('destination', $share['destination'])->increment('charged_back_amount', (int) $share['amount']);
                }

                $this->postings->chargedBack($locked, $chargeback);

                event(new ChargebackRecorded($locked, $chargeback));

                return $chargeback;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->sameOrConflict(PaymentChargeback::query()->where('reference', $reference)->firstOrFail(), $payment, $amount);
        }
    }

    /** The platform won the dispute: the chargeback is posted back (the fee stays). Safe to call twice. */
    public function won(PaymentChargeback $chargeback, ?User $by = null): PaymentChargeback
    {
        return DB::transaction(function () use ($chargeback, $by): PaymentChargeback {
            $locked = Payment::query()->lockForUpdate()->findOrFail($chargeback->payment_id);
            $row    = PaymentChargeback::query()->lockForUpdate()->findOrFail($chargeback->getKey());

            if ($row->status === PaymentChargeback::WON) {
                return $row;
            }

            $row->forceFill(['status' => PaymentChargeback::WON, 'won_at' => now(), 'won_by' => $by?->getKey()])->save();
            $locked->forceFill(['charged_back_amount' => max(0, (int) $locked->charged_back_amount - $row->amount)])->save();

            foreach ($row->splits ?? [] as $share) {
                $locked->splits()->where('destination', $share['destination'])->decrement('charged_back_amount', (int) $share['amount']);
            }

            $this->postings->chargebackWon($locked, $row);

            event(new ChargebackWon($locked, $row));

            return $row;
        });
    }

    private function sameOrConflict(PaymentChargeback $existing, Payment $payment, ?Money $amount): PaymentChargeback
    {
        if ((int) $existing->payment_id !== (int) $payment->getKey() || ($amount !== null && $amount->minor !== $existing->amount)) {
            throw ChargebackNotAllowed::conflict($existing->reference);
        }

        return $existing;
    }
}
