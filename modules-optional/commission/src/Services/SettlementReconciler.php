<?php

declare(strict_types=1);

namespace Modules\Commission\Services;

use App\Models\User;
use App\Support\ProjectCurrency;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Commission\Models\CommissionReconciliation;
use Modules\Commission\Models\CommissionReconciliationItem;
use Modules\Ledger\AccountType;
use Modules\Payments\Contracts\ReportsSettlements;
use Modules\Payments\Models\PaymentDestination;
use Modules\Payments\Services\GatewayManager;

/**
 * Compares what the gateway says it paid to each split destination in a window with what the ledger says the destination
 * earned (earnings posted less refund debts). It writes a record and moves no money; the admin looks at the differences.
 * Reasons for a difference that are NOT errors: gateway fees taken from the provider's share, settlement dates that differ
 * from the posting date, a refund the gateway took back later. Hence the window, the tolerance and the acknowledge state.
 */
class SettlementReconciler
{
    public function __construct(private readonly GatewayManager $gateways) {}

    /** Whether the configured payment driver can report settlements at all. */
    public function supported(?string $driver = null): bool
    {
        return $this->gateways->driver($driver) instanceof ReportsSettlements;
    }

    /** Null when the driver cannot report settlements ("not supported": nothing is faked). */
    public function run(CarbonInterface $from, CarbonInterface $to, ?string $driver = null, ?User $by = null): ?CommissionReconciliation
    {
        $gateway = $this->gateways->driver($driver);

        if (! $gateway instanceof ReportsSettlements) {
            return null;
        }

        $currency = ProjectCurrency::code();
        $reported = [];

        foreach ($gateway->settlementReport($from, $to) as $row) {
            $reported[$row['destination']] = ($reported[$row['destination']] ?? 0) + (int) $row['paid_minor'];
        }

        $ledger = $this->ledgerByDestination($gateway->name(), $from, $to);
        $names  = array_values(array_unique(array_merge(array_keys($reported), array_keys($ledger))));
        sort($names);

        return DB::transaction(function () use ($from, $to, $gateway, $by, $names, $reported, $ledger, $currency): CommissionReconciliation {
            $tolerance = (int) config('commission.reconcile_tolerance_minor', 0);
            $run       = (new CommissionReconciliation)->forceFill(['driver' => $gateway->name(), 'from_at' => $from, 'to_at' => $to, 'run_by' => $by?->getKey()]);
            $run->save();

            $mismatches = 0;

            foreach ($names as $destination) {
                $l    = $ledger[$destination]['minor'] ?? 0;
                $r    = $reported[$destination]        ?? 0;
                $diff = $r - $l;
                $bad  = abs($diff) > $tolerance;
                $mismatches += $bad ? 1 : 0;

                (new CommissionReconciliationItem)->forceFill([
                    'reconciliation_id' => $run->getKey(), 'destination' => $destination, 'provider_id' => $ledger[$destination]['provider_id'] ?? null,
                    'currency'          => $currency, 'ledger_minor' => $l, 'reported_minor' => $r, 'difference_minor' => $diff,
                    'status'            => $bad ? CommissionReconciliationItem::MISMATCH : CommissionReconciliationItem::MATCHED,
                ])->save();
            }

            $run->forceFill(['mismatches' => $mismatches])->save();

            return $run->load('items');
        });
    }

    /**
     * What the ledger says each destination of the driver earned in the window: its earnings (refunds the gateway took back
     * from its wallet lower them). Debts (provider_owes: chargebacks, refunds the platform bore) are not netted by the
     * gateway: they are collected by hand (providers module), so they are not part of the comparison.
     *
     * @return array<string, array{minor: int, provider_id: int|null}>
     */
    private function ledgerByDestination(string $driver, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = DB::table('ledger_lines as l')
            ->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->join('ledger_accounts as a', 'a.id', '=', 'l.account_id')
            ->join('payment_destinations as d', fn ($j) => $j->on('d.id', '=', 'a.owner_id')->where('a.owner_type', '=', (new PaymentDestination)->getMorphClass()))
            ->where('d.driver', $driver)->where('a.type', AccountType::EARNINGS)
            ->where('e.created_at', '>=', $from)->where('e.created_at', '<', $to)
            ->groupBy('d.destination', 'd.owner_type', 'd.owner_id', 'a.type')
            ->selectRaw('d.destination, d.owner_type, d.owner_id, a.type, sum(l.amount) as amount')->get();

        $out = [];

        foreach ($rows as $row) {
            // earnings are credit-normal (credits are negative lines); a refund the gateway took back from the wallet is a debit
            $minor = -(int) $row->amount;
            $entry = $out[$row->destination] ?? ['minor' => 0, 'provider_id' => null];

            $entry['minor'] += $minor;
            $entry['provider_id'] ??= $row->owner_type === 'provider' ? (int) $row->owner_id : null;
            $out[$row->destination] = $entry;
        }

        return $out;
    }
}
