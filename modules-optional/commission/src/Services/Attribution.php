<?php

declare(strict_types=1);

namespace Modules\Commission\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\AccountType;
use Modules\Ledger\Platform;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentDestination;
use Modules\Providers\Models\Provider;

/**
 * Finds the commission postings of the ledger that are not on a statement yet, and names the provider each one belongs to.
 *
 * The ledger posts the platform's commission and VAT to the platform account: earned (entry kinds in INVOICE_KINDS: a
 * paid split payment, a chargeback won back) or given back (CREDIT_KINDS: the platform's part of a refund or of a
 * chargeback); only the entry's meta carries the payment id. A refund of the platform's own sale (`payment.sale_refund`)
 * is not commission and is not listed. A
 * posting is attributed to a provider only in the exact case: the payment has ONE split destination and that
 * destination's row is linked to a provider. Anything else is "unattributed" with a reason, never guessed and never dropped:
 * it is listed to the admin and counted at every close (council 2026-12-10-commission-design).
 */
class Attribution
{
    public const NO_PAYMENT = 'no_payment';

    public const SEVERAL_DESTINATIONS = 'several_destinations';

    public const NO_DESTINATION = 'no_destination';

    public const DESTINATION_NOT_LINKED = 'destination_not_linked';

    public const REFUND_ORIGINAL_NOT_INVOICED = 'refund_original_not_invoiced';

    /** Ledger entry kinds that earn commission: a line of a tax invoice. */
    public const INVOICE_KINDS = ['payment.paid_commission', 'payment.chargeback_won'];

    /** Ledger entry kinds that give commission back: a line of a credit note pointing at the invoiced payment. */
    public const CREDIT_KINDS = ['payment.refund_split', 'payment.chargeback_split'];

    /** @var array<int, Payment|null> */
    private array $payments = [];

    /**
     * The commission postings not yet on a statement, one row per ledger entry: id, created_at, kind, meta (json
     * string), vat_rate, and the signed commission and VAT in minor units (a refund is negative).
     */
    public function candidates(): Builder
    {
        return DB::table('ledger_entries as e')
            ->join('ledger_lines as l', 'l.entry_id', '=', 'e.id')
            ->join('ledger_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.owner_type', Platform::TYPE)
            ->whereIn('a.type', [AccountType::COMMISSION, AccountType::VAT_PAYABLE])
            ->whereIn('e.kind', [...self::INVOICE_KINDS, ...self::CREDIT_KINDS])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('commission_lines as cl')->whereColumn('cl.ledger_entry_id', 'e.id'))
            ->groupBy('e.id', 'e.created_at', 'e.kind', 'e.meta', 'e.vat_rate')
            ->orderBy('e.id')
            ->selectRaw("e.id, e.created_at, e.kind, e.meta, e.vat_rate, -coalesce(sum(case when a.type = 'commission' then l.amount else 0 end), 0) as commission, -coalesce(sum(case when a.type = 'vat_payable' then l.amount else 0 end), 0) as vat");
    }

    /** @return array{0: int|null, 1: string|null, 2: int|null} provider id, the reason when there is none, the payment id */
    public function resolve(object $row): array
    {
        $meta      = json_decode((string) $row->meta, true) ?: [];
        $paymentId = isset($meta['payment_id']) ? (int) $meta['payment_id'] : null;
        $payment   = $paymentId ? $this->payment($paymentId) : null;

        if ($payment === null) {
            return [null, self::NO_PAYMENT, $paymentId];
        }

        $splits = $payment->splits()->get();

        if ($splits->count() !== 1) {
            return [null, $splits->isEmpty() ? self::NO_DESTINATION : self::SEVERAL_DESTINATIONS, $paymentId];
        }

        $destination = PaymentDestination::query()->where(['driver' => $payment->driver, 'destination' => $splits->first()->destination])->first();

        if ($destination === null || $destination->owner_type !== (new Provider)->getMorphClass() || ! $destination->owner_id) {
            return [null, self::DESTINATION_NOT_LINKED, $paymentId];
        }

        return [(int) $destination->owner_id, null, $paymentId];
    }

    public function payment(int $id): ?Payment
    {
        return $this->payments[$id] ??= Payment::query()->find($id);
    }
}
