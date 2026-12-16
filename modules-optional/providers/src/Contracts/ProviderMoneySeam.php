<?php

declare(strict_types=1);

namespace Modules\Providers\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\Providers\Exceptions\ProviderConflict;
use Modules\Providers\Models\Provider;

/**
 * Where a provider's money lives in the ledger, and how the gateway destination reaches it.
 *
 * The ledger owner of a provider's earnings and debts is not always the provider row: when payments posts split
 * earnings, the owner is the payment destination row (a provider may change its gateway destination id, so it can
 * have more than one). The providers module reads balances over `ledgerOwners()` and never assumes which models
 * they are.
 *
 * Without payments, `LocalMoneySeam` makes the provider itself the only owner (right for any module that posts to
 * the provider directly). With payments 0.6 or later, `PaymentsMoneySeam` adds the provider's PaymentDestination
 * rows and `linkDestination` links the row of the gateway id to the provider.
 */
interface ProviderMoneySeam
{
    /** @return list<Model> the ledger owners whose `earnings` and `provider_owes` accounts belong to this provider */
    public function ledgerOwners(Provider $provider): array;

    /** @throws ProviderConflict (PROVIDER_DESTINATION_TAKEN) when the id's ledger row belongs to someone else */
    public function assertDestinationFree(Provider $provider, string $gatewayDestinationId): void;

    /** The admin set (or changed) the provider's gateway destination id: link it where payments keeps its rows. */
    public function linkDestination(Provider $provider, ?string $gatewayDestinationId): void;
}
