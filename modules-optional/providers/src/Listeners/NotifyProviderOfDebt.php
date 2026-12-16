<?php

declare(strict_types=1);

namespace Modules\Providers\Listeners;

use App\Support\Money;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Ledger\AccountType;
use Modules\Ledger\Events\EntryPosted;
use Modules\Ledger\Models\LedgerAccount;
use Modules\Providers\Models\Provider;
use Modules\Providers\Support\ProviderNotifier;

/**
 * Tells the provider's owners when it comes to owe the platform (lead, 2026-12-13): any ledger entry that debits a
 * `provider_owes` account of the provider (its own row, or a payment destination linked to it), such as a chargeback
 * or a refund share the platform bore. After commit, once per entry (a replay posts no entry); never fails the posting.
 */
final class NotifyProviderOfDebt
{
    public function handle(EntryPosted $event): void
    {
        try {
            $owed = [];

            foreach ($event->entry->lines()->with('account')->get() as $line) {
                $account = $line->account;

                if (! $account instanceof LedgerAccount || $account->type !== AccountType::PROVIDER_OWES || (int) $line->amount <= 0) {
                    continue;
                }

                $provider = $this->providerOf($account);

                if ($provider !== null) {
                    $owed[$provider->getKey()] = [$provider, ($owed[$provider->getKey()][1] ?? 0) + (int) $line->amount, $account->currency];
                }
            }

            foreach ($owed as [$provider, $minor, $currency]) {
                ProviderNotifier::owners($provider, __('You owe the platform :amount :currency.', ['amount' => Money::ofMinor($minor, $currency)->toMajorString(), 'currency' => $currency]), 'provider_debt_created', [
                    'ledger_entry_id' => $event->entry->getKey(),
                    'kind'            => $event->entry->kind,
                    'amount_minor'    => $minor,
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** The provider behind a ledger owner: the provider row itself, or a model (a payment destination) linked to one. */
    private function providerOf(LedgerAccount $account): ?Provider
    {
        if ($account->owner_type === (new Provider)->getMorphClass()) {
            return Provider::query()->find($account->owner_id);
        }

        $class = Relation::getMorphedModel($account->owner_type);
        $owner = $class ? $class::query()->find($account->owner_id) : null;

        if ($owner !== null && $owner->getAttribute('owner_type') === (new Provider)->getMorphClass() && $owner->getAttribute('owner_id')) {
            return Provider::query()->find($owner->getAttribute('owner_id'));
        }

        return null;
    }
}
