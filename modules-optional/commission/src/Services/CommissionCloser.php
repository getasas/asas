<?php

declare(strict_types=1);

namespace Modules\Commission\Services;

use App\Support\ProjectCurrency;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Commission\Events\CommissionDocumentIssued;
use Modules\Commission\Events\CommissionStatementClosed;
use Modules\Commission\Events\CommissionUnattributed;
use Modules\Commission\Models\CommissionDocument;
use Modules\Commission\Models\CommissionLine;
use Modules\Commission\Models\CommissionSequence;
use Modules\Commission\Models\CommissionStatement;
use Modules\Commission\Support\Periods;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Models\Provider;

/**
 * Closes statement periods: for each provider, every attributed commission posting not yet invoiced and older than the
 * period's end becomes a line of that period's tax invoice (commission earned) or credit note (refunds), numbered
 * gapless in the same transaction. Closing the same period twice finds the first statement and changes nothing: the
 * provider row is locked, and (provider, period) is unique. The events go out after the transaction commits.
 */
class CommissionCloser
{
    public function __construct(private readonly Attribution $attribution, private readonly ProviderMoneySeam $seam, private readonly Ledger $ledger) {}

    /**
     * Closes every completed period that has commission waiting. Returns the new statements and the postings left out.
     *
     * @return array{statements: list<CommissionStatement>, unattributed: array<string, int>}
     */
    public function closeDue(?CarbonInterface $now = null, ?int $onlyProvider = null): array
    {
        $now ??= now();
        [, $lastEnd] = Periods::lastCompleted($now);
        $cutoff      = Periods::cutoff($lastEnd);

        $byProvider   = [];
        $unattributed = [];

        foreach ($this->attribution->candidates()->where('e.created_at', '<', $cutoff)->get() as $row) {
            [$providerId, $reason] = $this->attribution->resolve($row);

            if ($providerId === null) {
                $unattributed[$reason] = ($unattributed[$reason] ?? 0) + 1;

                continue;
            }

            if ($onlyProvider !== null && $providerId !== $onlyProvider) {
                continue;
            }

            $byProvider[$providerId]['ids'][] = $row->id;
            $byProvider[$providerId]['first'] ??= CarbonImmutable::parse($row->created_at);
        }

        $closed = [];

        foreach ($byProvider as $providerId => $info) {
            [$start, $end] = Periods::containing($info['first']);

            while ($end->lessThanOrEqualTo($lastEnd)) {
                $statement = $this->closePeriod((int) $providerId, $start, $end, $info['ids']);

                if ($statement !== null) {
                    $closed[] = $statement;
                }

                [$start, $end] = Periods::after($end);
            }
        }

        $left = $this->stillWaiting($cutoff, $unattributed);

        if ($left['unattributed'] !== []) {
            Event::dispatch(new CommissionUnattributed(array_sum($left['unattributed']), $left['unattributed']));
        }

        return ['statements' => $closed, 'unattributed' => $left['unattributed']];
    }

    /**
     * Closes one provider's period. Safe to call twice; returns null when the period is already closed or has nothing to invoice.
     *
     * @param  list<int>|null  $entryIds  ledger entries to consider (null: look them all up)
     */
    public function closePeriod(int $providerId, CarbonInterface $start, CarbonInterface $end, ?array $entryIds = null): ?CommissionStatement
    {
        $start = CarbonImmutable::instance($start)->setTimezone(Periods::timezone())->startOfDay();
        $end   = CarbonImmutable::instance($end)->setTimezone(Periods::timezone())->startOfDay();

        try {
            $result = DB::transaction(fn () => $this->close($providerId, $start, $end, $entryIds));
        } catch (UniqueConstraintViolationException) {
            return null; // another run closed it between our check and our insert
        }

        if ($result === null) {
            return null;
        }

        [$statement, $documents] = $result;

        foreach ($documents as $document) {
            Event::dispatch(new CommissionDocumentIssued($document));
        }

        Event::dispatch(new CommissionStatementClosed($statement));

        return $statement;
    }

    /** @return array{0: CommissionStatement, 1: list<CommissionDocument>}|null */
    private function close(int $providerId, CarbonImmutable $start, CarbonImmutable $end, ?array $entryIds): ?array
    {
        $provider = Provider::query()->lockForUpdate()->find($providerId);

        if ($provider === null || CommissionStatement::query()->where(['provider_id' => $providerId, 'period_start' => $start->toDateString(), 'period_end' => $end->toDateString()])->exists()) {
            return null;
        }

        $query = $this->attribution->candidates()->where('e.created_at', '<', Periods::cutoff($end));

        $rows = collect();

        foreach ($entryIds === null ? [null] : array_chunk($entryIds, 500) as $chunk) {
            $rows = $rows->merge((clone $query)->when($chunk !== null, fn ($q) => $q->whereIn('e.id', $chunk))->get());
        }

        $rows = $rows->filter(fn ($row) => $this->attribution->resolve($row)[0] === $providerId)->sortBy('id')->values();

        $paid    = $rows->whereIn('kind', Attribution::INVOICE_KINDS)->values();
        $refunds = [];
        $orphans = 0;

        foreach ($rows->whereIn('kind', Attribution::CREDIT_KINDS) as $row) {
            $original = $this->originalEntryId($row, $paid);

            if ($original === null) {
                $orphans++;

                continue;
            }

            $refunds[] = [$row, $original];
        }

        if ($paid->isEmpty() && $refunds === []) {
            return null;
        }

        $currency   = ProjectCurrency::code();
        $sumOf      = fn ($set, string $field): int => (int) collect($set)->sum(fn ($r) => (int) (is_array($r) ? $r[0]->{$field} : $r->{$field}));
        $commission = $sumOf($paid, 'commission') + $sumOf($refunds, 'commission');
        $vat        = $sumOf($paid, 'vat')        + $sumOf($refunds, 'vat');

        $statement = (new CommissionStatement)->forceFill([
            'provider_id'       => $providerId,
            'period_start'      => $start->toDateString(),
            'period_end'        => $end->toDateString(),
            'currency'          => $currency,
            'commission_minor'  => $commission,
            'vat_minor'         => $vat,
            'gross_minor'       => $commission + $vat,
            'refund_debt_minor' => $this->debtTaken($provider, $start, Periods::cutoff($end)),
            'closed_at'         => now(),
        ]);
        $statement->save();

        $documents = [];
        $lineIds   = []; // ledger entry id => line id, for the credit lines to point at

        if ($paid->isNotEmpty()) {
            $document    = $this->issue($statement, $provider, CommissionDocument::INVOICE, $end, $paid->all(), $currency, null);
            $documents[] = $document;

            foreach ($document->lines as $line) {
                $lineIds[(int) $line->ledger_entry_id] = (int) $line->id;
            }
        }

        if ($refunds !== []) {
            $originals = [];

            foreach ($refunds as [$refund, $original]) {
                $originals[(int) $refund->id] = $original;
            }

            $document    = $this->issue($statement, $provider, CommissionDocument::CREDIT_NOTE, $end, array_map(fn ($pair) => $pair[0], $refunds), $currency, $originals, $lineIds);
            $documents[] = $document;
        }

        return [$statement, $documents];
    }

    /**
     * Writes one document with its lines and a number from the series. `$originals` maps a refund entry id to the entry of
     * the payment it reverses; `$batchLines` maps entries invoiced in this same close to their line.
     *
     * @param  list<object>  $rows
     * @param  array<int, int>|null  $originals
     * @param  array<int, int>  $batchLines
     */
    private function issue(CommissionStatement $statement, Provider $provider, string $type, CarbonImmutable $periodEnd, array $rows, string $currency, ?array $originals, array $batchLines = []): CommissionDocument
    {
        [$series, $no, $number] = $this->nextNumber($periodEnd);

        $lines = [];

        foreach ($rows as $row) {
            $payment   = isset(json_decode((string) $row->meta, true)['payment_id']) ? $this->attribution->payment((int) json_decode((string) $row->meta, true)['payment_id']) : null;
            $reference = $payment?->reference;
            $original  = $originals[$row->id] ?? null;
            $lines[]   = [
                'ledger_entry_id'  => (int) $row->id,
                'payment_id'       => $payment?->getKey(),
                'payable_type'     => $payment?->payable_type,
                'payable_id'       => $payment?->payable_id,
                'description'      => match ($row->kind) {
                    'payment.chargeback_won'   => 'Commission on payment (dispute won) ',
                    'payment.chargeback_split' => 'Chargeback of commission on payment ',
                    default                    => $type === CommissionDocument::INVOICE ? 'Commission on payment ' : 'Refund of commission on payment ',
                }.$reference,
                'occurred_at'      => CarbonImmutable::parse($row->created_at)->toDateTimeString(),
                'net_minor'        => (int) $row->commission,
                'vat_minor'        => (int) $row->vat,
                'gross_minor'      => (int) $row->commission + (int) $row->vat,
                'vat_rate'         => $row->vat_rate,
                'original_line_id' => $original === null ? null : ($batchLines[$original] ?? CommissionLine::query()->where('ledger_entry_id', $original)->value('id')),
            ];
        }

        $net        = array_sum(array_column($lines, 'net_minor'));
        $vat        = array_sum(array_column($lines, 'vat_minor'));
        $buyer      = $this->buyer($provider);
        $seller     = (array) config('commission.seller');
        $references = null;

        if ($type === CommissionDocument::CREDIT_NOTE) {
            $ids        = array_filter(array_column($lines, 'original_line_id'));
            $references = CommissionDocument::query()->whereIn('id', CommissionLine::query()->whereIn('id', $ids)->pluck('document_id'))->orderBy('id')->pluck('number')->all();
        }

        $issued = now();
        $hash   = hash('sha256', json_encode([$type, $number, $issued->toIso8601String(), $currency, $seller, $buyer, $references, $lines], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $document = (new CommissionDocument)->forceFill([
            'statement_id' => $statement->getKey(), 'type' => $type, 'series' => $series, 'sequence_no' => $no, 'number' => $number,
            'issued_at'    => $issued, 'currency' => $currency, 'net_minor' => $net, 'vat_minor' => $vat, 'gross_minor' => $net + $vat,
            'seller'       => $seller, 'buyer' => $buyer, 'references' => $references, 'content_hash' => $hash,
        ]);
        $document->save();

        foreach ($lines as $line) {
            (new CommissionLine)->forceFill($line + ['statement_id' => $statement->getKey(), 'document_id' => $document->getKey()])->save();
        }

        return $document->load('lines');
    }

    /**
     * The next number of the series. The sequence row is locked until the transaction ends: a rollback gives the number
     * back, and two closes never take the same one.
     *
     * @return array{0: string, 1: int, 2: string}
     */
    private function nextNumber(CarbonImmutable $periodEnd): array
    {
        $prefix = (string) config('commission.prefix', 'COM');
        $series = config('commission.numbering', 'yearly') === 'continuous' ? $prefix : $prefix.'-'.$periodEnd->year;

        CommissionSequence::query()->insertOrIgnore(['series' => $series, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $row = CommissionSequence::query()->where('series', $series)->lockForUpdate()->firstOrFail();
        $no  = (int) $row->last_number + 1;

        CommissionSequence::query()->where('id', $row->getKey())->update(['last_number' => $no, 'updated_at' => now()]);

        return [$series, $no, $series.'-'.str_pad((string) $no, 6, '0', STR_PAD_LEFT)];
    }

    /** What the document says about the provider at issue time. A missing VAT number is recorded, not refused. */
    private function buyer(Provider $provider): array
    {
        return [
            'provider_id'             => $provider->getKey(),
            'name_ar'                 => $provider->name_ar,
            'name_en'                 => $provider->name_en,
            'vat_number'              => $provider->tax_number,
            'vat_registered'          => filled($provider->tax_number),
            'commercial_registration' => $provider->commercial_registration,
            'phone'                   => $provider->contact_phone,
            'email'                   => $provider->contact_email,
        ];
    }

    /** The entry of the payment a refund posting reverses, when that payment's commission is invoiced or is in this close. */
    private function originalEntryId(object $refund, $paid): ?int
    {
        $paymentId = json_decode((string) $refund->meta, true)['payment_id'] ?? null;

        if ($paymentId === null) {
            return null;
        }

        $inBatch = $paid->first(fn ($row) => $row->kind === 'payment.paid_commission' && (int) (json_decode((string) $row->meta, true)['payment_id'] ?? 0) === (int) $paymentId);

        if ($inBatch) {
            return (int) $inBatch->id;
        }

        $entry = DB::table('ledger_entries')->where('kind', 'payment.paid_commission')->where('meta->payment_id', (int) $paymentId)->value('id');

        return $entry !== null && CommissionLine::query()->where('ledger_entry_id', $entry)->exists() ? (int) $entry : null;
    }

    /**
     * What the provider came to owe in the period (chargebacks and refunds the platform bore; collected by hand in the
     * providers module, never taken from this statement): information only.
     */
    private function debtTaken(Provider $provider, CarbonImmutable $start, CarbonImmutable $cutoff): int
    {
        $accountIds = [];

        foreach ($this->seam->ledgerOwners($provider) as $owner) {
            $account = $this->ledger->account($owner, AccountType::PROVIDER_OWES, ProjectCurrency::code());

            if ($account !== null) {
                $accountIds[] = $account->getKey();
            }
        }

        if ($accountIds === []) {
            return 0;
        }

        return (int) DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->whereIn('l.account_id', $accountIds)->where('l.amount', '>', 0)
            ->where('e.created_at', '>=', Periods::cutoff($start->subDay()))->where('e.created_at', '<', $cutoff)->sum('l.amount');
    }

    /**
     * Everything still waiting, with the reason: unattributed postings, and refunds whose payment is not invoiced.
     *
     * @param  array<string, int>  $unattributed  the reasons already counted
     * @return array{unattributed: array<string, int>}
     */
    private function stillWaiting(CarbonImmutable $cutoff, array $unattributed): array
    {
        foreach ($this->attribution->candidates()->where('e.created_at', '<', $cutoff)->whereIn('e.kind', Attribution::CREDIT_KINDS)->get() as $row) {
            [$providerId] = $this->attribution->resolve($row);

            if ($providerId !== null && $this->originalEntryId($row, collect()) === null) {
                $unattributed[Attribution::REFUND_ORIGINAL_NOT_INVOICED] = ($unattributed[Attribution::REFUND_ORIGINAL_NOT_INVOICED] ?? 0) + 1;
            }
        }

        return ['unattributed' => $unattributed];
    }
}
