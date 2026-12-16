<?php

declare(strict_types=1);

namespace Modules\Payments\Services;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Ledger\Support\Rounding;
use Modules\Ledger\Support\VatLine;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentChargeback;
use Modules\Payments\Models\PaymentDestination;
use Modules\Payments\Models\PaymentRefund;

/**
 * Posts every money movement of a payment to the ledger. Called by PaymentService inside the transaction that changes
 * the payment or refund status, so a payment is never paid and unrecorded: if a posting fails the status change rolls
 * back and the gateway delivers again. The keys use our own references (the merchant reference we sent to the gateway),
 * so a replay posts nothing and reconciliation matches one to one; the gateway ids are kept in the entry's meta.
 *
 * Posted (the platform holds no users' money; these are records, not balances):
 *  - paid, no split: receivable -> `sales` of the platform.
 *  - paid, split on: per destination receivable -> `earnings` of the destination; the rest of the payment (the platform's
 *    part, gross) is commission plus VAT on it: receivable -> `commission` and `vat_payable` of the platform
 *    (VatLine::fromGross at the project's VAT rate; the rate and rule are recorded on the entry).
 *  - refund succeeded: refunds / receivable for the whole amount (kind `payment.refunded`), then the part each side bears:
 *    - split on (kind `payment.refund_split`): per destination `earnings` / refunds. The gateway takes the destination's
 *      share back from the destination itself (Tap reverses it from the retailer's wallet), so the provider earned less;
 *      it owes the platform nothing (payments 0.9: before, this posted `provider_owes`, which counted the money twice).
 *      A share marked `borne: platform` (a refund the gateway took from the platform, posted by an admin) is a debt
 *      instead: `provider_owes` / refunds. The platform's part: `commission` and `vat_payable` / refunds.
 *    - no split, the platform's own sale (kind `payment.sale_refund`, payments 0.9: was `payment.refund_split`):
 *      `sales` and `vat_payable` / refunds. Commission does not read it: it is not commission.
 *    A refund made in the gateway dashboard on a split payment has an unknown split: only the first entry is posted
 *    and `refunds` stays open until an admin posts the split (RefundCorrections::postSplit).
 *  - refund the platform bore (an admin says the gateway did not take a destination's share back from it, e.g. after
 *    the destination was paid out; kind `payment.refund_borne`): `provider_owes` / `earnings` of the destination.
 *  - chargeback lost (recorded by an admin, Chargebacks): `chargebacks` / receivable for the amount the gateway took
 *    from the platform (kind `payment.chargeback`); per destination `provider_owes` / chargebacks (its own share only,
 *    lead 2026-12-13; kind `payment.chargeback_split`); the platform's part reverses `commission` and `vat_payable`
 *    (kind `payment.chargeback_split`, a credit note in commission) or `sales` (kind `payment.sale_chargeback`); the
 *    chargeback fee `gateway_fees` / receivable of the platform (kind `payment.chargeback_fee`). Won: every entry but
 *    the fee is posted back (kinds `payment.chargeback_won`, `payment.sale_chargeback_won`).
 *  - void and failed payments move no money: nothing is posted.
 *
 * Gateway fee (option payments.fees: platform default | provider), when the gateway reported one: receivable -> `gateway_fees`
 * of the bearer (the platform, or each destination pro rata to its part). A refund that gets part of the fee back posts
 * the opposite for the part the gateway returned. Nothing is posted when the gateway reports no fee.
 */
final class PaymentLedger
{
    /** Platform revenue from its own sales (split off, or a split payment that is all the platform's). Credit-normal; registered by the provider. */
    public const SALES = 'sales';

    /** What the gateway took back from the platform for chargebacks, less what the providers owe back. Debit-normal; registered by the provider. */
    public const CHARGEBACKS = 'chargebacks';

    /** A destination share whose refund the platform bore (the gateway did not take it from the destination). */
    public const BORNE_BY_PLATFORM = 'platform';

    public function __construct(private readonly Ledger $ledger) {}

    /** A payment became paid (captured). Safe to call twice: the second call posts nothing. */
    public function paid(Payment $payment): void
    {
        $this->postPaid($payment);
        $this->postFee($payment);
    }

    private function postPaid(Payment $payment): void
    {
        $total  = $payment->money();
        $splits = $payment->splits()->orderBy('destination')->get();
        $base   = 'payment:'.$payment->reference;
        $meta   = $this->meta($payment);

        if ($splits->isEmpty()) {
            // A sale that says its VAT (meta.sale: rate and the price before VAT, for example a subscription) is posted as
            // sales and vat_payable, the VAT of the line at its own rate. Anything that does not add up to the amount is
            // posted whole as sales, so a wrong hint never unbalances the books.
            if ($sale = $this->saleLine($payment)) {
                $lines = [Line::debit(new Platform, AccountType::RECEIVABLE, $total), Line::credit(new Platform, self::SALES, $sale->net)];

                if ($sale->vat->minor > 0) {
                    $lines[] = Line::credit(new Platform, AccountType::VAT_PAYABLE, $sale->vat);
                }

                $this->ledger->post($this->key("{$base}:paid"), 'payment.paid', $lines, "Payment {$payment->reference}", $meta, Rounding::RATE_PART_HALF_UP, $sale->rate);

                return;
            }

            $this->ledger->post($this->key("{$base}:paid"), 'payment.paid', [
                Line::debit(new Platform, AccountType::RECEIVABLE, $total),
                Line::credit(new Platform, self::SALES, $total),
            ], "Payment {$payment->reference}", $meta);

            return;
        }

        $shared = 0;

        foreach ($splits as $split) {
            $share = $split->money();
            $shared += $split->amount;

            $this->ledger->post($this->key("{$base}:paid:to:{$split->destination}"), 'payment.paid_split', [
                Line::debit(new Platform, AccountType::RECEIVABLE, $share),
                Line::credit($this->destination($payment, $split->destination), AccountType::EARNINGS, $share),
            ], "Payment {$payment->reference}", $meta);
        }

        $rest = $total->minor - $shared;

        if ($rest <= 0) {
            return;
        }

        [$net, $vat, $rate] = $this->platformPart(Money::ofMinor($rest, $total->currency), $this->vatRate());
        $lines              = [Line::debit(new Platform, AccountType::RECEIVABLE, Money::ofMinor($rest, $total->currency))];

        if ($net->minor > 0) {
            $lines[] = Line::credit(new Platform, AccountType::COMMISSION, $net);
        }

        if ($vat->minor > 0) {
            $lines[] = Line::credit(new Platform, AccountType::VAT_PAYABLE, $vat);
        }

        $this->ledger->post($this->key("{$base}:paid:platform"), 'payment.paid_commission', $lines, "Payment {$payment->reference}", $meta, Rounding::RATE_PART_HALF_UP, $rate);
    }

    /** A refund succeeded (ours, settled by hand, or one seen at the gateway). Safe to call twice. */
    public function refunded(Payment $payment, PaymentRefund $refund): void
    {
        $this->postRefunded($payment, $refund);
        $this->postFeeReturned($payment, $refund);
    }

    private function postRefunded(Payment $payment, PaymentRefund $refund): void
    {
        $amount   = $refund->money();
        $base     = 'refund:'.$refund->reference;
        $meta     = $this->refundMeta($payment, $refund);
        $hasSplit = $payment->splits()->exists();
        $unknown  = $hasSplit && $refund->splits === null;

        $this->ledger->post($this->key($base), 'payment.refunded', [
            Line::debit(new Platform, AccountType::REFUNDS, $amount),
            Line::credit(new Platform, AccountType::RECEIVABLE, $amount),
        ], "Refund {$refund->reference}", $unknown ? $meta + ['split_unknown' => true] : $meta);

        if ($unknown) {
            return; // refunds stays open (a visible balance) until an admin posts the split (RefundCorrections::postSplit)
        }

        $this->refundParts($payment, $refund);
    }

    /**
     * The part each side bears of a succeeded refund whose split is known. Called by postRefunded, and by
     * RefundCorrections once an admin gave the split of a dashboard refund. Safe to call twice.
     */
    public function refundParts(Payment $payment, PaymentRefund $refund): void
    {
        $this->takeBack(
            payment: $payment,
            base: 'refund:'.$refund->reference,
            amount: $refund->money(),
            shares: $refund->splits ?? [],
            counter: AccountType::REFUNDS,
            meta: $this->refundMeta($payment, $refund),
            description: "Refund {$refund->reference}",
            splitKind: 'payment.refund_split',
            saleKind: 'payment.sale_refund',
            before: $this->takenBefore($payment, refundId: (int) $refund->getKey()),
            chargeback: false,
        );
    }

    /**
     * An admin says the gateway did not take `$amount` of `$destination`'s share of a succeeded refund back from the
     * destination (for example the destination was already paid out and the gateway took it from the platform): the
     * provider keeps that money, so its earnings come back and it owes the platform the same. `$reference` is the
     * gateway's or the admin's reference for it. Once per destination and refund; a replay posts nothing.
     */
    public function refundBorneByPlatform(Payment $payment, PaymentRefund $refund, string $destination, Money $amount, string $reference, ?string $note = null): LedgerEntry
    {
        $owner = $this->destination($payment, $destination);

        return $this->ledger->post($this->key("refund:{$refund->reference}:borne:{$destination}"), 'payment.refund_borne', [
            Line::debit($owner, AccountType::PROVIDER_OWES, $amount),
            Line::credit($owner, AccountType::EARNINGS, $amount),
        ], "Refund {$refund->reference} borne by the platform", $this->refundMeta($payment, $refund) + ['destination' => $destination, 'reference' => $reference, 'note' => $note]);
    }

    /** A chargeback the platform lost (recorded by an admin). Safe to call twice. */
    public function chargedBack(Payment $payment, PaymentChargeback $chargeback): void
    {
        $amount = $chargeback->money();
        $base   = 'chargeback:'.$chargeback->reference;
        $meta   = $this->chargebackMeta($payment, $chargeback);

        $this->ledger->post($this->key($base), 'payment.chargeback', [
            Line::debit(new Platform, self::CHARGEBACKS, $amount),
            Line::credit(new Platform, AccountType::RECEIVABLE, $amount),
        ], "Chargeback {$chargeback->reference}", $meta);

        $this->takeBack(
            payment: $payment,
            base: $base,
            amount: $amount,
            shares: $chargeback->splits ?? [],
            counter: self::CHARGEBACKS,
            meta: $meta,
            description: "Chargeback {$chargeback->reference}",
            splitKind: 'payment.chargeback_split',
            saleKind: 'payment.sale_chargeback',
            before: $this->takenBefore($payment, chargebackId: (int) $chargeback->getKey()),
            chargeback: true,
        );

        if ($chargeback->fee > 0) { // the platform bears the chargeback fee (lead, 2026-12-13)
            $fee = Money::ofMinor($chargeback->fee, $chargeback->currency);

            $this->ledger->post($this->key("{$base}:fee"), 'payment.chargeback_fee', [
                Line::debit(new Platform, AccountType::GATEWAY_FEES, $fee),
                Line::credit(new Platform, AccountType::RECEIVABLE, $fee),
            ], "Chargeback fee {$chargeback->reference}", $meta);
        }
    }

    /**
     * The platform won the dispute: every entry of the chargeback but the fee is posted back, line for line (the
     * provider's debt is cleared, the commission and VAT are earned again). Safe to call twice.
     */
    public function chargebackWon(Payment $payment, PaymentChargeback $chargeback): void
    {
        $base    = 'chargeback:'.$chargeback->reference;
        $keys    = [$this->key($base), $this->key("{$base}:platform")];
        $wonKind = ['payment.chargeback' => 'payment.chargeback_won', 'payment.chargeback_split' => 'payment.chargeback_won', 'payment.sale_chargeback' => 'payment.sale_chargeback_won'];

        foreach ($chargeback->splits ?? [] as $share) {
            $keys[] = $this->key("{$base}:to:{$share['destination']}");
        }

        $entries = LedgerEntry::query()->whereIn('idempotency_key', $keys)->with('lines.account')->orderBy('id')->get();

        foreach ($entries as $entry) {
            $lines = [];

            foreach ($entry->lines as $line) {
                $owner   = $this->ownerOf($line->account->owner_type, (int) $line->account->owner_id);
                $money   = Money::ofMinor(abs((int) $line->amount), $line->account->currency);
                $lines[] = $line->amount > 0 ? Line::credit($owner, $line->account->type, $money) : Line::debit($owner, $line->account->type, $money);
            }

            $this->ledger->post($this->key($entry->idempotency_key.':won'), $wonKind[$entry->kind] ?? 'payment.chargeback_won', $lines, "Chargeback {$chargeback->reference} won", $this->chargebackMeta($payment, $chargeback) + ['won' => true], $entry->rule, $entry->vat_rate);
        }
    }

    /**
     * Posts who bears an amount the gateway took back (a refund, or a chargeback): the counter account (`refunds` or
     * `chargebacks`) is credited and, against it:
     *  - no split (the platform's own sale): `sales` and its VAT, rounded on the running total of everything taken back
     *    so far, so the pieces add back to exactly the VAT of the sale (50+50 of 100 at 15% gives back 13, not 14);
     *  - each destination's share: a refund lowers its `earnings` (the gateway took it from the destination), unless
     *    marked borne by the platform; a chargeback is its debt (`provider_owes`), the gateway took it from the platform;
     *  - the platform's part: its `commission` and `vat_payable`, at the rate the payment was posted with, rounded on
     *    the running total of the platform's parts taken back so far.
     *
     * @param  list<array{destination: string, amount: int, borne?: string}>  $shares
     * @param  array<string, mixed>  $meta
     * @param  array{sale: int, platform: int}  $before  what was already taken back of the sale, and of the platform's part
     */
    private function takeBack(Payment $payment, string $base, Money $amount, array $shares, string $counter, array $meta, string $description, string $splitKind, string $saleKind, array $before, bool $chargeback): void
    {
        if (! $payment->splits()->exists()) {
            if ($sale = $this->saleLine($payment)) {
                $gross = $sale->gross->minor;
                $vatTo = intdiv(2 * $sale->vat->minor * min($before['sale'] + $amount->minor, $gross) + $gross, 2 * $gross);
                $vatBy = intdiv(2 * $sale->vat->minor * min($before['sale'], $gross) + $gross, 2 * $gross);
                $vat   = Money::ofMinor($vatTo - $vatBy, $amount->currency);
                $net   = $amount->subtract($vat);
                $lines = [Line::credit(new Platform, $counter, $amount)];

                if ($net->minor > 0) {
                    $lines[] = Line::debit(new Platform, self::SALES, $net);
                }

                if ($vat->minor > 0) {
                    $lines[] = Line::debit(new Platform, AccountType::VAT_PAYABLE, $vat);
                }

                $this->ledger->post($this->key("{$base}:platform"), $saleKind, $lines, $description, $meta, Rounding::RATE_PART_HALF_UP, $sale->rate);

                return;
            }

            $this->ledger->post($this->key("{$base}:platform"), $saleKind, [
                Line::debit(new Platform, self::SALES, $amount),
                Line::credit(new Platform, $counter, $amount),
            ], $description, $meta);

            return;
        }

        $taken = 0;

        foreach ($shares as $share) {
            $money = Money::ofMinor((int) $share['amount'], $amount->currency);
            $taken += $money->minor;

            if ($money->minor <= 0) {
                continue;
            }

            $owes = $chargeback || ($share['borne'] ?? null) === self::BORNE_BY_PLATFORM;

            $this->ledger->post($this->key("{$base}:to:{$share['destination']}"), $splitKind, [
                Line::debit($this->destination($payment, (string) $share['destination']), $owes ? AccountType::PROVIDER_OWES : AccountType::EARNINGS, $money),
                Line::credit(new Platform, $counter, $money),
            ], $description, $meta + ($owes ? ['owed_by_destination' => true] : []));
        }

        $rest = $amount->minor - $taken;

        if ($rest <= 0) {
            return;
        }

        // The platform's part reverses its commission and the VAT on it at the rate the payment was posted with.
        $paidKey = $this->key('payment:'.$payment->reference.':paid:platform');
        $rate    = (string) (LedgerEntry::query()->where('idempotency_key', $paidKey)->value('vat_rate') ?? $this->vatRate());
        $part    = Money::ofMinor($rest, $amount->currency);

        // Rounded on the running total, not on each piece: the pieces then add back to exactly the commission and VAT of
        // the original split, whatever their sizes and order (50+50 of 100 at 15% reverses 13 VAT, not 14).
        $vatTo = $this->platformPart(Money::ofMinor($before['platform'] + $rest, $amount->currency), $rate)[1]->minor;
        $vatBy = $this->platformPart(Money::ofMinor($before['platform'], $amount->currency), $rate)[1]->minor;
        $vat   = Money::ofMinor($vatTo - $vatBy, $amount->currency);
        $net   = $part->subtract($vat);
        $lines = [Line::credit(new Platform, $counter, $part)];

        if ($net->minor > 0) {
            $lines[] = Line::debit(new Platform, AccountType::COMMISSION, $net);
        }

        if ($vat->minor > 0) {
            $lines[] = Line::debit(new Platform, AccountType::VAT_PAYABLE, $vat);
        }

        $this->ledger->post($this->key("{$base}:platform"), $splitKind, $lines, $description, $meta, Rounding::RATE_PART_HALF_UP, $rate);
    }

    /**
     * What was already taken back from the payment before this refund or chargeback: of the whole sale (succeeded
     * refunds and lost chargebacks), and of the platform's part (the same, less the destinations' shares; refunds whose
     * split is still unknown are left out). A won chargeback took nothing back.
     *
     * @return array{sale: int, platform: int}
     */
    private function takenBefore(Payment $payment, int $refundId = 0, int $chargebackId = 0): array
    {
        $sale = $platform = 0;

        foreach ($payment->refunds()->where('id', '!=', $refundId)->where('status', RefundStatus::Succeeded)->get() as $earlier) {
            $sale += $earlier->amount;

            if ($earlier->splits !== null) {
                $platform += $earlier->amount - (int) collect($earlier->splits)->sum('amount');
            }
        }

        foreach ($payment->chargebacks()->where('id', '!=', $chargebackId)->where('status', PaymentChargeback::LOST)->get() as $earlier) {
            $sale     += $earlier->amount;
            $platform += $earlier->amount - (int) collect($earlier->splits ?? [])->sum('amount');
        }

        return ['sale' => $sale, 'platform' => $platform];
    }

    /** @return array<string, mixed> */
    private function refundMeta(Payment $payment, PaymentRefund $refund): array
    {
        return $this->meta($payment) + ['refund_id' => $refund->getKey(), 'gateway_refund_id' => $refund->gateway_refund_id, 'source' => $refund->source];
    }

    /** @return array<string, mixed> */
    private function chargebackMeta(Payment $payment, PaymentChargeback $chargeback): array
    {
        return $this->meta($payment) + ['chargeback_id' => $chargeback->getKey(), 'chargeback_reference' => $chargeback->reference];
    }

    /** The ledger owner behind an account row: the platform, or the model of its morph alias. */
    private function ownerOf(string $type, int $id): Model|Platform
    {
        if ($type === Platform::TYPE) {
            return new Platform;
        }

        $class = Relation::getMorphedModel($type) ?? $type;

        return $class::query()->findOrFail($id);
    }

    /** The fee the gateway kept: debit `gateway_fees` of whoever bears it, credit `receivable` (the gateway pays us the rest). */
    private function postFee(Payment $payment): void
    {
        $fee = (int) $payment->gateway_fee;

        if ($fee <= 0) {
            return;
        }

        $this->ledger->post($this->key("payment:{$payment->reference}:fee"), 'payment.gateway_fee', $this->feeLines($payment, $fee, true), "Gateway fee of payment {$payment->reference}", $this->meta($payment) + ['fee_bearer' => $payment->gateway_fee_bearer]);
    }

    /** The part of the fee the gateway gave back with a refund, posted to the same bearers in the same proportion as the fee. */
    private function postFeeReturned(Payment $payment, PaymentRefund $refund): void
    {
        $fee = (int) $payment->gateway_fee;

        if ($fee <= 0 || ! $refund->gateway_fee_returned) {
            return;
        }

        $earlier = (int) $payment->refunds()->where('id', '!=', $refund->getKey())->where('status', RefundStatus::Succeeded)->sum('gateway_fee_returned');
        $back    = min((int) $refund->gateway_fee_returned, $fee - $earlier); // never more than the fee kept

        if ($back <= 0) {
            return;
        }

        $this->ledger->post($this->key("refund:{$refund->reference}:fee"), 'payment.gateway_fee_returned', $this->feeLines($payment, $back, false), "Gateway fee returned on refund {$refund->reference}", $this->meta($payment) + ['refund_id' => $refund->getKey(), 'fee_bearer' => $payment->gateway_fee_bearer]);
    }

    /**
     * Lines for `$amount` of the fee. `$charge` true: the bearers are debited, receivable credited; false (a return): the
     * opposite. Provider bearers share the original fee first, then `$amount` by those shares, so a return mirrors the charge.
     *
     * @return list<Line>
     */
    private function feeLines(Payment $payment, int $amount, bool $charge): array
    {
        $bearers = [];

        if ($payment->gateway_fee_bearer === 'provider') {
            $weights  = array_map('intval', $payment->splits()->orderBy('destination')->pluck('amount', 'destination')->all());
            $original = $this->shares((int) $payment->gateway_fee, $weights);
            $shares   = $amount === (int) $payment->gateway_fee ? $original : $this->shares($amount, $original);

            foreach ($shares as $destination => $share) {
                if ($share > 0) {
                    $bearers[] = [$this->destination($payment, (string) $destination), $share];
                }
            }
        } else {
            $bearers[] = [new Platform, $amount];
        }

        $lines = [];

        foreach ($bearers as [$owner, $share]) {
            $money   = Money::ofMinor($share, $payment->currency);
            $lines[] = $charge ? Line::debit($owner, AccountType::GATEWAY_FEES, $money) : Line::credit($owner, AccountType::GATEWAY_FEES, $money);
        }

        $total   = Money::ofMinor($amount, $payment->currency);
        $lines[] = $charge ? Line::credit(new Platform, AccountType::RECEIVABLE, $total) : Line::debit(new Platform, AccountType::RECEIVABLE, $total);

        return $lines;
    }

    /**
     * `$total` shared by `$weights` (key => weight): each takes the floor of its part, the leftover units go one each to
     * the largest remainders, ties by key. The shares always add up to `$total`.
     *
     * @param  array<string, int>  $weights
     * @return array<string, int>
     */
    private function shares(int $total, array $weights): array
    {
        $sum = array_sum($weights);

        if ($sum <= 0) {
            return array_fill_keys(array_keys($weights), 0);
        }

        $shares = $remainders = [];

        foreach ($weights as $key => $weight) {
            $shares[$key]     = intdiv($total * $weight, $sum);
            $remainders[$key] = ($total * $weight) % $sum;
        }

        $keys = array_keys($weights);
        usort($keys, fn ($a, $b) => [$remainders[$b], (string) $a] <=> [$remainders[$a], (string) $b]);

        for ($left = $total - array_sum($shares), $i = 0; $left > 0; $left--, $i++) {
            $shares[$keys[$i % count($keys)]]++;
        }

        return $shares;
    }

    /**
     * The platform's gross part split into commission (net) and the VAT on it. The part is gross because the
     * destinations' shares are what is left after commission and VAT (lead, 2026-12-09). Rate 0: all commission.
     *
     * @return array{0: Money, 1: Money, 2: string}
     */
    private function platformPart(Money $gross, string $rate): array
    {
        if (Rounding::percent($rate)->isZero()) {
            return [$gross, Money::ofMinor(0, $gross->currency), $rate];
        }

        $line = VatLine::fromGross($gross, $rate);

        return [$line->net, $line->vat, $rate];
    }

    /** The payment's sale line when it says its VAT (meta.sale) and the line adds up to the amount paid; else null. */
    private function saleLine(Payment $payment): ?VatLine
    {
        $sale = $payment->meta['sale'] ?? null;

        if (! is_array($sale) || ! isset($sale['vat_rate'], $sale['net_minor']) || ! is_numeric($sale['vat_rate']) || ! is_int($sale['net_minor']) || $sale['net_minor'] < 1) {
            return null;
        }

        $line = VatLine::fromNet(Money::ofMinor($sale['net_minor'], $payment->currency), (string) $sale['vat_rate']);

        return $line->gross->minor === $payment->amount ? $line : null;
    }

    private function vatRate(): string
    {
        return (string) config('project.vat_rate', '0');
    }

    /** The ledger owner of a destination, created on first use (a concurrent creation is read back). */
    private function destination(Payment $payment, string $destination): PaymentDestination
    {
        $attributes = ['driver' => $payment->driver, 'destination' => $destination];

        $found = PaymentDestination::query()->where($attributes)->first();

        if ($found) {
            return $found;
        }

        try {
            return DB::transaction(fn (): PaymentDestination => PaymentDestination::query()->forceCreate($attributes));
        } catch (UniqueConstraintViolationException) {
            // A locking read: a plain read would use this transaction's snapshot (REPEATABLE READ) and miss the row
            // the other transaction just committed.
            return PaymentDestination::query()->where($attributes)->sharedLock()->firstOrFail();
        }
    }

    /** @return array<string, mixed> */
    private function meta(Payment $payment): array
    {
        return ['payment_id' => $payment->getKey(), 'driver' => $payment->driver, 'gateway_reference' => $payment->gateway_reference];
    }

    /** A ledger key is at most 191 characters: a longer one is cut and ends with the hash of the whole. */
    private function key(string $key): string
    {
        return strlen($key) <= 191 ? $key : substr($key, 0, 130).'#'.sha1($key);
    }
}
