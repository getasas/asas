<?php

declare(strict_types=1);

namespace Modules\Providers\Support;

use Illuminate\Database\Eloquent\Model;
use Modules\Payments\Models\PaymentDestination;
use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Exceptions\ProviderConflict;
use Modules\Providers\Models\Provider;

/**
 * Used when the payments module is installed. Payments posts split earnings and refund debts to a
 * `PaymentDestination` row (a seller's id at the gateway), created on first use. A provider's ledger owners are:
 *
 *  - every destination row linked to it (`owner` = this provider), which keeps the history when the admin later
 *    changes the gateway id, and
 *  - the row of its current `gateway_destination_id`, linked on the spot (it may have been created by a payment
 *    before anyone linked it; linking changes nothing in the ledger).
 *
 * The provider itself stays an owner too, for modules that post to it directly. A row already linked to another
 * model is never taken over.
 */
final class PaymentsMoneySeam implements ProviderMoneySeam
{
    public static function available(): bool
    {
        return class_exists(PaymentDestination::class);
    }

    public function ledgerOwners(Provider $provider): array
    {
        $this->linkCurrent($provider);

        $linked = PaymentDestination::query()->where('owner_type', $provider->getMorphClass())->where('owner_id', $provider->getKey())->orderBy('id')->get();

        return [$provider, ...$linked->all()];
    }

    public function assertDestinationFree(Provider $provider, string $gatewayDestinationId): void
    {
        $foreign = PaymentDestination::query()->where('destination', $gatewayDestinationId)->whereNotNull('owner_type')
            ->where(fn ($q) => $q->where('owner_type', '!=', $provider->getMorphClass())->orWhere('owner_id', '!=', $provider->getKey()))
            ->exists();

        if ($foreign) {
            throw new ProviderConflict('PROVIDER_DESTINATION_TAKEN', __('This gateway destination is already linked to another owner.'));
        }
    }

    public function linkDestination(Provider $provider, ?string $gatewayDestinationId): void
    {
        $this->linkCurrent($provider);
    }

    /** Link the unlinked rows (any driver) of the provider's current gateway destination id. */
    private function linkCurrent(Provider $provider): void
    {
        $id = $provider->gateway_destination_id;

        if ($id === null || $id === '') {
            return;
        }

        PaymentDestination::query()->where('destination', $id)->whereNull('owner_type')->get()
            ->each(fn (Model $row) => $row->linkTo($provider));
    }
}
