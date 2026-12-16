<?php

declare(strict_types=1);

namespace Modules\Providers\Support;

use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Models\Provider;

/** Default seam: the provider itself owns its ledger accounts and nothing else needs linking. */
final class LocalMoneySeam implements ProviderMoneySeam
{
    public function ledgerOwners(Provider $provider): array
    {
        return [$provider];
    }

    public function assertDestinationFree(Provider $provider, string $gatewayDestinationId): void
    {
        // Nothing else holds a row for the id without payments.
    }

    public function linkDestination(Provider $provider, ?string $gatewayDestinationId): void
    {
        // The id is stored on the provider row; there is no other place to link it to yet.
    }
}
